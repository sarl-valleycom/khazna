#!/usr/bin/env bash
#
# Portable deploy script. Run it from the app directory on staging first.
# Adjust APP_DIR, PHP_BIN, COMPOSER_BIN or NPM_BIN through the environment.
#
# The frontend (public/build) is not in git and is rebuilt on every deploy, so
# it always matches the code being deployed:
#   - With Node on the server, this script builds it (npm ci, npm run build).
#   - Without Node, deploy/release.sh builds it on a computer that has Node and
#     uploads it to public/build-next, stamped with the commit it was built
#     from. This script refuses to deploy unless that stamp is the commit it is
#     about to deploy, so an old frontend can never be served with new code.
set -euo pipefail

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
NPM_BIN="${NPM_BIN:-npm}"
QUEUE_RESTART="${QUEUE_RESTART:-1}"
# Shared hosting caps how many threads one account may run, and the build's
# Rust tools (rolldown, Tailwind, Lightning CSS) start one per CPU core by
# default, so on a many-core host the build panics with "Resource temporarily
# unavailable". A couple of threads are plenty for this app.
BUILD_THREADS="${BUILD_THREADS:-2}"

BUILD_DIR=public/build
NEXT_BUILD_DIR=public/build-next
STAMP=.commit

cd "$APP_DIR"

stamp_of() {
    cat "$1/$STAMP" 2>/dev/null || true
}

HAS_NPM=1
if ! command -v "$NPM_BIN" >/dev/null 2>&1; then
    HAS_NPM=0
fi

# Everything that can be checked is checked before the site goes down. The
# fetched commit is the one deployed: a push arriving meanwhile waits for the
# next deploy instead of slipping in without a matching frontend.
git fetch --quiet
TARGET="$(git rev-parse '@{u}')"

if [ "$HAS_NPM" = "0" ] \
    && [ "$(stamp_of "$NEXT_BUILD_DIR")" != "$TARGET" ] \
    && [ "$(stamp_of "$BUILD_DIR")" != "$TARGET" ]; then
    printf 'npm is not available here, and no frontend built for %s was uploaded.\n' "${TARGET:0:7}" >&2
    printf 'Run deploy/release.sh from a computer with Node, or install Node on this server.\n' >&2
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

# Drop the previous release's cached routes and config before building: the
# build generates the frontend's route helpers from the routes Laravel loads,
# and a stale route cache leaves out every route added since, which fails the
# build ("Could not load .../actions/...Controller").
"$PHP_BIN" artisan optimize:clear

if [ "$HAS_NPM" = "1" ]; then
    "$NPM_BIN" ci
    RAYON_NUM_THREADS="$BUILD_THREADS" \
        ROLLDOWN_WORKER_THREADS="$BUILD_THREADS" \
        ROLLDOWN_MAX_BLOCKING_THREADS="$BUILD_THREADS" \
        TOKIO_WORKER_THREADS="$BUILD_THREADS" \
        UV_THREADPOOL_SIZE="$BUILD_THREADS" \
        "$NPM_BIN" run build
    printf '%s\n' "$TARGET" > "$BUILD_DIR/$STAMP"
    rm -rf "$NEXT_BUILD_DIR"
elif [ "$(stamp_of "$NEXT_BUILD_DIR")" = "$TARGET" ]; then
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
"$PHP_BIN" artisan optimize

if [ "$QUEUE_RESTART" = "1" ]; then
    "$PHP_BIN" artisan queue:restart
fi

"$PHP_BIN" artisan up

trap - ERR

printf 'Deployed %s.\n' "$(git log --oneline -1)"
