PHP_IMAGE ?= ghcr.io/mintopia/php:8.5-cli
COMPOSER_BIN ?= $(shell command -v composer)

DB_HOST ?= 127.0.0.1
DB_PORT ?= 5432
DB_DATABASE ?= imladris_test
DB_USERNAME ?= imladris
DB_PASSWORD ?= imladris
REDIS_HOST ?= 127.0.0.1
REDIS_PORT ?= 6379
REDIS_DB ?= 0
REDIS_PREFIX ?= imladris-test:
EVIDENCE_TEST_S3_ENDPOINT ?= http://127.0.0.1:8333
EVIDENCE_TEST_S3_KEY ?= imladris
EVIDENCE_TEST_S3_SECRET ?= imladris-local-secret
PEST_PROCESSES ?= 4
PEST_ARGS ?=

SERVICE_ENV := DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD REDIS_HOST REDIS_PORT REDIS_DB REDIS_PREFIX EVIDENCE_TEST_S3_ENDPOINT EVIDENCE_TEST_S3_KEY EVIDENCE_TEST_S3_SECRET
export $(SERVICE_ENV)

PHP := docker run --rm --network host --user $(shell id -u):$(shell id -g) \
	-e HOME=/tmp -e COMPOSER_HOME=/tmp/composer $(foreach v,$(SERVICE_ENV),-e $(v)) \
	-v $(COMPOSER_BIN):/usr/local/bin/composer:ro -v $(CURDIR):/app -w /app $(PHP_IMAGE)

CONTRACTS := openapi.json resources/js/types/generated.d.ts

.PHONY: check php-check php-lint php-test check-rest js-check cli-check release-check check-generated gen fmt install database ocsf ocsf-check ocsf-upstream

check: php-check ocsf-check check-generated js-check cli-check release-check

install: vendor/autoload.php node_modules/.package-lock.json

vendor/autoload.php: composer.json composer.lock
	$(PHP) composer install --no-interaction --prefer-dist
	@touch $@

node_modules/.package-lock.json: package.json package-lock.json
	npm ci
	@touch $@

database: vendor/autoload.php
	$(PHP) php bin/ensure-database.php

php-check: php-lint php-test

php-lint: vendor/autoload.php
	$(PHP) vendor/bin/pint --test
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G --no-progress

php-test: vendor/autoload.php database
	$(PHP) vendor/bin/pest --parallel $(if $(PEST_PROCESSES),--processes=$(PEST_PROCESSES)) $(PEST_ARGS)

check-rest: php-lint ocsf-check check-generated js-check cli-check release-check

# The transformer skips output its manifest calls unchanged, even after a hand edit.
gen: vendor/autoload.php database
	rm -f resources/js/types/typescript-transformer-manifest.json
	$(PHP) php artisan typescript:transform
	$(PHP) php artisan wayfinder:generate
	$(PHP) php artisan scramble:export --path=openapi.json

# The pinned OCSF schemas under resources/ocsf are vendored: `make ocsf` is the only thing that calls the schema server, and
# `ocsf-check` (offline) fails when they were edited by hand or are incomplete. `ocsf-upstream` compares with the server.
ocsf: vendor/autoload.php
	$(PHP) php artisan ocsf:vendor

ocsf-check: vendor/autoload.php
	$(PHP) php artisan ocsf:verify

ocsf-upstream: vendor/autoload.php
	$(PHP) php artisan ocsf:vendor --upstream

check-generated: vendor/autoload.php
	@tmp=$$(mktemp -d); trap 'rm -rf $$tmp' EXIT; \
	for f in $(CONTRACTS); do mkdir -p $$tmp/$$(dirname $$f); cp $$f $$tmp/$$f; done; \
	$(MAKE) -s gen >/dev/null || exit 1; \
	status=0; \
	for f in $(CONTRACTS); do \
		cmp -s $$tmp/$$f $$f || { echo "$$f is stale: run 'make gen' and commit the result"; status=1; }; \
	done; \
	exit $$status

js-check: node_modules/.package-lock.json check-generated
	npx biome check .
	npx vue-tsc --noEmit
	npx vitest run
	npx vite build

release-check:
	python3 -m unittest discover -s .github/scripts

cli-check:
	cd cli && uv sync --locked --quiet
	cd cli && uv run ruff format --check .
	cd cli && uv run ruff check .
	cd cli && uv run mypy
	cd cli && uv run pytest

fmt: vendor/autoload.php
	$(PHP) vendor/bin/pint
	npx biome check --write .
	cd cli && uv run ruff format . && uv run ruff check --fix .
