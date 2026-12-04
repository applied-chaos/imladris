#!/bin/sh
# run a php tool in the gate image: dk.sh vendor/bin/pint
exec docker run --rm --network host --user $(id -u):$(id -g) -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -e DB_HOST -e DB_PORT -e DB_DATABASE -e DB_USERNAME -e DB_PASSWORD -e REDIS_HOST -e REDIS_PORT -e REDIS_DB -e REDIS_PREFIX -v /usr/local/bin/composer:/usr/local/bin/composer:ro -v "$PWD":/app -w /app ghcr.io/mintopia/php:8.5-cli "$@"
