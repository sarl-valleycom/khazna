#!/usr/bin/env bash
#
# Deploy. Run it on your computer, from the project folder, on the branch the
# server deploys (main by default), after pushing:
#
#   deploy/release.sh
#
# It builds the frontend here, uploads it to the server's public/build-next,
# stamped with the commit it was built from, then runs deploy/deploy.sh there.
# The server never builds anything and keeps no node_modules; it only accepts
# a build for the exact commit it deploys.
#
# Settings come from deploy/release.env (not in git; copy release.env.example)
# or the environment: DEPLOY_HOST (required, user@server), DEPLOY_PORT (SSH
# port, default 22), DEPLOY_DIR (the app folder on the server, default
# /var/www/khazna), DEPLOY_BRANCH (default main), SERVER_PHP_BIN and
# SERVER_COMPOSER_BIN (only if php or composer need a full path there), NPM_BIN.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [ -f deploy/release.env ]; then
    # shellcheck source=/dev/null
    . deploy/release.env
fi

DEPLOY_HOST="${DEPLOY_HOST:?Set DEPLOY_HOST in deploy/release.env, for example DEPLOY_HOST=user@khazna.example.com}"
DEPLOY_PORT="${DEPLOY_PORT:-22}"
DEPLOY_DIR="${DEPLOY_DIR:-/var/www/khazna}"
DEPLOY_BRANCH="${DEPLOY_BRANCH:-main}"
NPM_BIN="${NPM_BIN:-npm}"

SSH=(ssh -p "$DEPLOY_PORT")
RSYNC_SSH="ssh -p $DEPLOY_PORT"

# The server deploys what is on GitHub, so the build must come from exactly
# that commit: no local edits, nothing unpushed, nothing missing.
git fetch --quiet origin "$DEPLOY_BRANCH"
TARGET="$(git rev-parse "origin/$DEPLOY_BRANCH")"

if [ "$(git rev-parse HEAD)" != "$TARGET" ]; then
    printf 'This folder is not at origin/%s (%s). Run: git switch %s && git pull --ff-only\n' \
        "$DEPLOY_BRANCH" "${TARGET:0:7}" "$DEPLOY_BRANCH" >&2
    exit 1
fi

if [ -n "$(git status --porcelain)" ]; then
    printf 'This folder has uncommitted changes, so the build would not match GitHub. Commit or stash them first.\n' >&2
    git status --short >&2
    exit 1
fi

printf 'Building the frontend for %s...\n' "$(git log --oneline -1)"
"$NPM_BIN" ci --no-audit --no-fund
# The build generates route helpers from the routes Laravel loads; a cached
# route list from local work would leave out newer routes.
php artisan route:clear >/dev/null
"$NPM_BIN" run build
printf '%s\n' "$TARGET" > public/build/.commit

# The server used to build the frontend itself; its node_modules (tens of
# thousands of files) is no longer used. Removing it first also makes room on
# a host that limits how many files an account may have.
printf 'Removing the unused node_modules on %s...\n' "$DEPLOY_HOST"
"${SSH[@]}" "$DEPLOY_HOST" "rm -rf '$DEPLOY_DIR/node_modules'"

printf 'Uploading to %s:%s/public/build-next...\n' "$DEPLOY_HOST" "$DEPLOY_DIR"
rsync -a --delete -e "$RSYNC_SSH" public/build/ "$DEPLOY_HOST:$DEPLOY_DIR/public/build-next/"

# Run this commit's deploy script, not the copy on the server: that one is
# from the previous release until the deploy has pulled the new code.
REMOTE_SCRIPT="/tmp/khazna-deploy-${TARGET:0:12}.sh"
rsync -a -e "$RSYNC_SSH" deploy/deploy.sh "$DEPLOY_HOST:$REMOTE_SCRIPT"

REMOTE_ENV="APP_DIR='$DEPLOY_DIR'"
if [ -n "${SERVER_PHP_BIN:-}" ]; then
    REMOTE_ENV="$REMOTE_ENV PHP_BIN='$SERVER_PHP_BIN'"
fi
if [ -n "${SERVER_COMPOSER_BIN:-}" ]; then
    REMOTE_ENV="$REMOTE_ENV COMPOSER_BIN='$SERVER_COMPOSER_BIN'"
fi

printf 'Deploying on %s...\n' "$DEPLOY_HOST"
# A login shell, so php and composer are found as in an interactive session.
"${SSH[@]}" "$DEPLOY_HOST" "bash -lc \"$REMOTE_ENV bash '$REMOTE_SCRIPT'; status=\\\$?; rm -f '$REMOTE_SCRIPT'; exit \\\$status\""
