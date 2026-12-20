#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/home/u825551938/domains/thuhashop.com/public_html/workroom"
PHP_BIN="/opt/alt/php83/usr/bin/php"
if [ ! -x "$PHP_BIN" ]; then
  PHP_BIN="$(command -v php)"
fi

cd "$APP_DIR"

# Fetch latest deploy branch built by GitHub Actions
git fetch -q origin deploy

LOCAL_SHA="$(git rev-parse HEAD)"
REMOTE_SHA="$(git rev-parse origin/deploy)"

if [ "$LOCAL_SHA" != "$REMOTE_SHA" ]; then
  echo "[$(date -Iseconds)] New deploy detected: $LOCAL_SHA -> $REMOTE_SHA"
  git reset --hard origin/deploy

  if [ -f "$APP_DIR/backend/.env" ]; then
    "$PHP_BIN" "$APP_DIR/backend/artisan" migrate --force --no-interaction
    "$PHP_BIN" "$APP_DIR/backend/artisan" config:cache --no-interaction
    "$PHP_BIN" "$APP_DIR/backend/artisan" route:cache --no-interaction
    "$PHP_BIN" "$APP_DIR/backend/artisan" queue:restart --no-interaction || true
  fi
  echo "[$(date -Iseconds)] Deploy sync completed cleanly."
fi
