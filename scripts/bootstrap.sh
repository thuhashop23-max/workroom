#!/usr/bin/env bash
set -euo pipefail

DB_NAME="$1"
DB_PASS="$2"
ADMIN_EMAIL="$3"
ADMIN_PASS="$4"

APP_DIR="/home/u825551938/domains/thuhashop.com/public_html/workroom"
BACKEND_DIR="$APP_DIR/backend"
PHP_BIN="/opt/alt/php83/usr/bin/php"
if [ ! -x "$PHP_BIN" ]; then
  PHP_BIN="$(command -v php)"
fi

cd "$BACKEND_DIR"

mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/imports storage/app/exports
chmod -R 775 bootstrap/cache storage

if [ ! -f .env ]; then
  cp .env.production.template .env
  chmod 600 .env
fi

"$PHP_BIN" -r '
$env = file_get_contents(".env");
$env = preg_replace("/^DB_DATABASE=.*/m", "DB_DATABASE=" . $argv[1], $env);
$env = preg_replace("/^DB_USERNAME=.*/m", "DB_USERNAME=" . $argv[1], $env);
$env = preg_replace("/^DB_PASSWORD=.*/m", "DB_PASSWORD=" . $argv[2], $env);
file_put_contents(".env", $env);
' "$DB_NAME" "$DB_PASS"

if ! grep -q "^APP_KEY=base64:" .env; then
  "$PHP_BIN" artisan key:generate --force --no-interaction
fi

"$PHP_BIN" artisan migrate --force --no-interaction
"$PHP_BIN" artisan db:seed --class=RolesAndPermissionsSeeder --force --no-interaction
"$PHP_BIN" artisan db:seed --class=DefaultSettingsSeeder --force --no-interaction
"$PHP_BIN" artisan nexcall:create-admin --name="NovoNex Super Admin" --email="$ADMIN_EMAIL" --password="$ADMIN_PASS" --no-interaction
"$PHP_BIN" artisan config:cache --no-interaction
"$PHP_BIN" artisan route:cache --no-interaction

echo "BOOTSTRAP_SUCCESS"
