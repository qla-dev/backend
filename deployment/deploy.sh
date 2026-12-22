#!/usr/bin/env sh
# Freightbook backend post-deploy steps.
#
# Run this on the server AFTER new code is in place (git pull / upload + composer install),
# from any directory. It is idempotent and safe to run on every redeploy.
#
# What it does, in order:
#   1. storage:link  -> symlinks public/storage -> storage/app/public so uploaded files
#                       (avatars, covers: storage/app/public/profile/<hash>.<ext>) are served
#                       at {APP_URL}/storage/...  Without this link those URLs return 404.
#   2. migrate       -> applies NEW, forward-only migrations (e.g. users.cover_url). Never
#                       runs fresh/reset/refresh/wipe; no existing data is dropped.
#   3. cache rebuild -> clears and recaches config/route/view, restarts queue workers.
#
# NOTE: `migrate --force` only skips the interactive production confirmation for FORWARD
# migrations. It does NOT bypass any destructive safeguard and never drops tables or rows.

set -eu

# Resolve the Laravel backend root (the directory that holds `artisan`), two levels up
# from this script (backend/deployment/deploy.sh -> backend/).
SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
APP_DIR=$(CDPATH= cd -- "$SCRIPT_DIR/.." && pwd)
cd "$APP_DIR"

if [ ! -f artisan ]; then
  echo "deploy.sh: could not find artisan in $APP_DIR" >&2
  exit 1
fi

PHP="${PHP_BIN:-php}"

echo "==> storage:link (public/storage -> storage/app/public)"
# storage:link is a no-op if the link already exists; --force recreates a stale/broken one.
"$PHP" artisan storage:link --force || "$PHP" artisan storage:link || true

echo "==> migrate (forward-only, non-interactive)"
"$PHP" artisan migrate --force

echo "==> rebuilding caches"
"$PHP" artisan config:clear
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
"$PHP" artisan queue:restart || true

echo "==> deploy steps complete"
