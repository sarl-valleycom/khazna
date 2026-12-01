#!/usr/bin/env bash
#
# Deploy to a server that has no Node. Run it on your computer, from the
# project folder, on the branch the server deploys (main by default):
#
#   DEPLOY_HOST=user@server deploy/release.sh
#
# It builds the frontend here, uploads it to the server's public/build-next,
# stamped with the commit it was built from, then runs deploy/deploy.sh there.
# The server only accepts a build for the exact commit it deploys.
#
# Settings (environment): DEPLOY_HOST (required), DEPLOY_DIR (the app folder on
# the server, default /var/www/khazna), DEPLOY_BRANCH (default main), NPM_BIN.
set -euo pipefail

DEPLOY_HOST="${DEPLOY_HOST:?Set DEPLOY_HOST, for example DEPLOY_HOST=user@khazna.example.com}"
DEPLOY_DIR="${DEPLOY_DIR:-/var/www/khazna}"
DEPLOY_BRANCH="${DEPLOY_BRANCH:-main}"
NPM_BIN="${NPM_BIN:-npm}"

cd "$(dirname "${BASH_SOURCE[0]}")/.."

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
"$NPM_BIN" run build
printf '%s\n' "$TARGET" > public/build/.commit

printf 'Uploading to %s:%s/public/build-next...\n' "$DEPLOY_HOST" "$DEPLOY_DIR"
rsync -a --delete public/build/ "$DEPLOY_HOST:$DEPLOY_DIR/public/build-next/"

# Run this commit's deploy script, not the copy on the server: that one is
# from the previous release until the deploy has pulled the new code.
REMOTE_SCRIPT="/tmp/khazna-deploy-${TARGET:0:12}.sh"
rsync -a deploy/deploy.sh "$DEPLOY_HOST:$REMOTE_SCRIPT"

printf 'Deploying on %s...\n' "$DEPLOY_HOST"
ssh "$DEPLOY_HOST" "APP_DIR='$DEPLOY_DIR' bash '$REMOTE_SCRIPT'; status=\$?; rm -f '$REMOTE_SCRIPT'; exit \$status"
