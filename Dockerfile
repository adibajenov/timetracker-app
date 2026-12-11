# syntax=docker/dockerfile:1.7

ARG PHP_VERSION=8.5
ARG NODE_VERSION=22

# Source of the Node.js binaries. Debian (glibc) based, because package.json
# pins linux-x64-gnu native binaries that do not work on Alpine (musl).
FROM node:${NODE_VERSION}-bookworm-slim AS node


# ---------------------------------------------------------------------------
# base: PHP-FPM + nginx + supervisor, shared by every other stage
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm AS base

COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# mbstring, pdo_sqlite, fileinfo, tokenizer, xml and ctype ship with the base image.
RUN apt-get update \
    && apt-get install -y --no-install-recommends nginx supervisor curl unzip git \
    && install-php-extensions pdo_mysql bcmath gd zip intl opcache pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/app.ini /usr/local/etc/php/conf.d/99-app.ini
COPY docker/php/fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

WORKDIR /var/www/html
EXPOSE 80

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["supervisord", "-n", "-c", "/etc/supervisord.conf"]


# ---------------------------------------------------------------------------
# vendor: production Composer dependencies (cached until composer.lock changes)
# ---------------------------------------------------------------------------
FROM base AS vendor

WORKDIR /app
COPY composer.json composer.lock ./
# --no-scripts: post-update-cmd runs boost:update, a dev-only package.
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist


# ---------------------------------------------------------------------------
# tooling: base + Node.js (used by the frontend build and the dev image)
# ---------------------------------------------------------------------------
FROM base AS tooling

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx


# ---------------------------------------------------------------------------
# frontend: Vite build. The Wayfinder plugin runs `php artisan`, so this stage
# needs PHP, vendor/ and the full application source next to Node.
# ---------------------------------------------------------------------------
FROM tooling AS frontend

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY --from=vendor /app/vendor ./vendor
COPY . .
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
    && composer dump-autoload --optimize --no-dev --no-scripts

# Dummy key: artisan only needs the app to boot, nothing is encrypted at build time.
ENV APP_ENV=production \
    APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=
RUN npm run build


# ---------------------------------------------------------------------------
# prod: final runtime image (build with --target prod)
# ---------------------------------------------------------------------------
FROM base AS prod

COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/98-opcache.ini

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=frontend /app/public/build ./public/build

RUN mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --optimize --classmap-authoritative --no-dev --no-scripts \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr


# ---------------------------------------------------------------------------
# dev: source is bind-mounted by compose.yaml; vendor/ and node_modules/ live
# in named volumes so Windows binaries on the host never leak into the container.
# ---------------------------------------------------------------------------
FROM tooling AS dev

COPY docker/vite-dev.sh /usr/local/bin/vite-dev.sh
RUN chmod +x /usr/local/bin/vite-dev.sh

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APP_ENV=local
