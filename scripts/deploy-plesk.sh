#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"

cd "$ROOT_DIR"

restore_application() {
    "$PHP_BIN" artisan up >/dev/null 2>&1 || true
}

trap restore_application EXIT

"$PHP_BIN" artisan down || true

"$COMPOSER_BIN" install --no-dev --prefer-dist --optimize-autoloader --no-interaction

"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan db:seed --class=VariantSeeder --force
"$PHP_BIN" artisan storage:link || true

if [ -L public/images ]; then
    unlink public/images
elif [ -e public/images ]; then
    echo "public/images exists and is not a symlink" >&2
    exit 1
fi
ln -s "$ROOT_DIR/storage/app/public/images" public/images

"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache

"$PHP_BIN" artisan image-service:check

"$PHP_BIN" artisan up

trap - EXIT
