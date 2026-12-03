.PHONY: check py-check web-check fmt openapi install

install:
	uv sync
	cd web && npm ci

check: py-check web-check

py-check:
	uv run ruff format --check .
	uv run ruff check .
	uv run mypy
	uv run pytest

web-check:
	cd web && npm run -s gen:api && git diff --exit-code -- src/app/api-schema.ts
	cd web && npx biome check .
	cd web && npx tsc -b
	cd web && npx vitest run
	cd web && npx vite build

fmt:
	uv run ruff format .
	uv run ruff check --fix .
	cd web && npx biome check --write .

openapi:
	uv run python -m imladris.server.openapi > openapi.json
	uv run python -m imladris.server.features.imports.bundle > import-bundle.schema.json
	cd web && npm run -s gen:api
