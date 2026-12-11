#!/bin/sh
# Shared entrypoint for the web, queue, scheduler and vite containers.
set -eu

cd /var/www/html

# Run artisan as www-data when started as root, so files it writes stay readable by php-fpm.
artisan() {
    if [ "$(id -u)" = "0" ]; then
        runuser -u www-data -- php artisan "$@"
    else
        php artisan "$@"
    fi
}

# Dev only: vendor/ lives in an empty named volume on the first run.
if [ ! -f vendor/autoload.php ]; then
    echo "[entrypoint] vendor/ is missing, running composer install"
    composer install --no-interaction --prefer-dist
fi

# APP_KEY must come from the environment or a .env file.
if [ -z "${APP_KEY:-}" ] && ! grep -qs '^APP_KEY=.\+' .env; then
    if [ "${APP_ENV:-}" = "production" ]; then
        echo "[entrypoint] APP_KEY is not set. Refusing to start in production." >&2
        exit 1
    fi
    echo "[entrypoint] No APP_KEY found, creating .env from .env.example"
    [ -f .env ] || cp .env.example .env
    php artisan key:generate --force
fi

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache

if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data storage bootstrap/cache
fi

if [ "${APP_ENV:-}" = "production" ]; then
    artisan config:cache
    artisan route:cache
    artisan view:cache
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "[entrypoint] Running migrations"
    artisan migrate --force
fi

exec "$@"
