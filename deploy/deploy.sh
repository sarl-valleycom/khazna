#!/usr/bin/env bash
#
# Server side of a deploy. Do not run it by hand: run deploy/release.sh on your
# computer, which builds the frontend there, uploads it and then runs this
# script on the server. (It can be run here by hand only after such an upload.)
# Adjust APP_DIR, PHP_BIN or COMPOSER_BIN through the environment.
#
# The frontend (public/build) is not in git and the server never builds it: no
# Node and no node_modules here, which keeps tens of thousands of files off a
# host that limits how many files an account may have. release.sh uploads the
# build to public/build-next, stamped with the commit it was built from, and
# this script refuses to deploy unless that stamp is the commit it is about to
# deploy, so an old frontend can never be served with new code.
set -euo pipefail

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
QUEUE_RESTART="${QUEUE_RESTART:-1}"

BUILD_DIR=public/build
NEXT_BUILD_DIR=public/build-next
STAMP=.commit

cd "$APP_DIR"

stamp_of() {
    cat "$1/$STAMP" 2>/dev/null || true
}

# Left over from when the server built the frontend; nothing here uses it.
rm -rf node_modules

# Everything that can be checked is checked before the site goes down. The
# fetched commit is the one deployed: a push arriving meanwhile waits for the
# next deploy instead of slipping in without a matching frontend.
git fetch --quiet
TARGET="$(git rev-parse '@{u}')"

if [ "$(stamp_of "$NEXT_BUILD_DIR")" != "$TARGET" ] \
    && [ "$(stamp_of "$BUILD_DIR")" != "$TARGET" ]; then
    printf 'No frontend built for %s was uploaded.\n' "${TARGET:0:7}" >&2
    printf 'Deploy from your computer with deploy/release.sh: it builds, uploads and runs this script.\n' >&2
    exit 1
fi

# Before the merge succeeds nothing has changed, so a failure there simply
# brings the site back up. After it, the code, assets and schema may be out of
# step, so the site deliberately stays in maintenance mode: serving traffic
# would be worse than downtime. Fix the cause, then re-run or roll back by
# hand and run `artisan up`.
released=0

on_error() {
    if [ "$released" = "0" ]; then
        printf 'Deploy failed before any change was applied; bringing the app back up.\n' >&2
        "$PHP_BIN" artisan up || true
    else
        printf 'Deploy failed part-way; the app is left in maintenance mode if it was taken down. Fix the problem and re-run, or roll back, then run "%s artisan up".\n' "$PHP_BIN" >&2
    fi
}

trap on_error ERR

"$PHP_BIN" artisan down --retry=60 || true

git merge --ff-only "$TARGET"
released=1

"$COMPOSER_BIN" install --no-dev --prefer-dist --no-interaction --optimize-autoloader

# A leftover dev-server marker would make every page load its assets from a
# Vite server that does not exist here.
rm -f public/hot

if [ "$(stamp_of "$NEXT_BUILD_DIR")" = "$TARGET" ]; then
    rm -rf "$BUILD_DIR"
    mv "$NEXT_BUILD_DIR" "$BUILD_DIR"
    printf 'Using the uploaded frontend built for %s.\n' "${TARGET:0:7}"
else
    printf 'The frontend in %s is already built for %s.\n' "$BUILD_DIR" "${TARGET:0:7}"
fi

if [ ! -f "$BUILD_DIR/manifest.json" ] || [ "$(stamp_of "$BUILD_DIR")" != "$TARGET" ]; then
    printf 'The frontend in %s does not match %s. The app stays in maintenance mode.\n' "$BUILD_DIR" "${TARGET:0:7}" >&2
    false
fi

"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan optimize

if [ "$QUEUE_RESTART" = "1" ]; then
    "$PHP_BIN" artisan queue:restart
fi

"$PHP_BIN" artisan up

trap - ERR

printf 'Deployed %s.\n' "$(git log --oneline -1)"
