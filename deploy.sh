#!/usr/bin/env bash
set -euo pipefail

APP_DIR=/var/www/timetracker
BRANCH=demo
HEALTH_URL=https://example.com/up

cd "$APP_DIR"

# Always leave maintenance mode, even if a step fails
trap 'php artisan up || true' EXIT

echo "→ Entering maintenance mode"
php artisan down --retry=60 || true

PREV=$(git rev-parse HEAD)
echo "→ Previous commit: $PREV"

echo "→ Pulling $BRANCH"
git fetch origin "$BRANCH"
git reset --hard "origin/$BRANCH"

echo "→ Installing PHP dependencies"
composer install --no-dev --optimize-autoloader --no-interaction

echo "→ Building frontend"
npm ci
npm run build

echo "→ Running migrations"
php artisan migrate --force

echo "→ Rebuilding caches"
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "→ Reloading PHP-FPM and queue workers"
sudo /usr/bin/systemctl reload php8.5-fpm
php artisan queue:restart

echo "→ Leaving maintenance mode"
php artisan up

echo "→ Health check"
if ! curl -fsS --max-time 15 "$HEALTH_URL" > /dev/null; then
  echo "Health check FAILED. Previous commit was $PREV"
  exit 1
fi

echo "→ Done. Deployed $(git rev-parse --short HEAD)"