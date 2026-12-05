FROM ghcr.io/mintopia/php:8.5-frankenphp

RUN apk add --no-cache git unzip nodejs npm \
    && rm -rf /tmp/.npm

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY docker/hooks/01-app-owner docker/hooks/02-node-modules docker/hooks/05-reverb-proxy /docker-entrypoint.d/

# Classic (non-worker) FrankenPHP: no LARAVEL_OCTANE, so PHP edits apply on the next request.
ENV PHP_INI_MODE=development \
    PHP_MEMORY_LIMIT=512M \
    COMPOSER_HOME=/tmp/composer
