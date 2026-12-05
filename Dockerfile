# syntax=docker/dockerfile:1

ARG PHP_BASE=ghcr.io/mintopia/php
ARG PHP_TAG=8.5

FROM composer:2 AS composer

FROM ${PHP_BASE}:${PHP_TAG}-cli AS vendor
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_HOME=/tmp/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY artisan ./
COPY bootstrap ./bootstrap
COPY config ./config
COPY app ./app
COPY database ./database
COPY routes ./routes
COPY public ./public
COPY resources ./resources
RUN composer install --no-dev --classmap-authoritative --no-interaction \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs

FROM vendor AS generated
RUN APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
    php artisan typescript:transform \
    && APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
    php artisan wayfinder:generate --skip-database

FROM --platform=$BUILDPLATFORM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.ts tsconfig.json ./
COPY resources ./resources
COPY --from=generated /app/resources/js ./resources/js
RUN npx vite build

FROM vendor AS app
COPY --from=assets /app/public/build ./public/build

FROM ${PHP_BASE}:${PHP_TAG}-frankenphp AS web
ENV PUID=10001 \
    PGID=10001 \
    LARAVEL_OCTANE=true \
    LARAVEL_OCTANE_WORKERS=4 \
    LARAVEL_OPTIMIZE=true \
    APP_ENV=production \
    APP_DEBUG=false \
    PHP_UPLOAD_MAX_FILESIZE=72M \
    PHP_POST_MAX_SIZE=72M
WORKDIR /app
# ADR 0026: websocket upgrades go to the reverb service, so browsers use the app hostname.
COPY docker/hooks/05-reverb-proxy /docker-entrypoint.d/
COPY --from=app --chown=10001:10001 /app /app
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s \
    CMD wget -q -O /dev/null http://127.0.0.1:8080/healthz || exit 1

FROM ${PHP_BASE}:${PHP_TAG}-cli AS cli
ENV PUID=10001 \
    PGID=10001 \
    PHP_MEMORY_LIMIT=1G \
    LARAVEL_OPTIMIZE=true \
    APP_ENV=production \
    APP_DEBUG=false
WORKDIR /app
COPY --from=app --chown=10001:10001 /app /app
CMD ["php", "artisan", "horizon"]
