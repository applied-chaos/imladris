# Decision: PHP 8.5, Laravel and PostgreSQL for the server; Python for the CLI

Status: accepted
Date: 2026-12-04

## Context
ADR 0004 chose Python (FastAPI) for the server. Planning TLP/PAP, live updates, cookie sessions and background work showed each needed hand-built answers (session store, CSRF, WebSocket fan-out, queues, OIDC login) that Laravel provides as maintained packages. No one runs 0.1.0rc2, so there is no data to migrate. The CLI's job (parsers, Enrichment) still depends on Python's forensic libraries.

## Decision
- The server is rebuilt in PHP 8.5 with Laravel: Octane on FrankenPHP for HTTP, Horizon for queues, Reverb for WebSockets, Socialite for OIDC login, Passport for API tokens.
- PostgreSQL stays the only database, with the guarantees ADR 0004 relied on (transactional DDL, triggers, `set_config` scoped to a transaction for ADR 0010, CIDR types). Valkey holds sessions, cache and queues.
- Images are `ghcr.io/mintopia/php:8.5-frankenphp` for web and `8.5-cli` for Horizon, the scheduler, Reverb and migrations, from one Dockerfile.
- Target is any PostgreSQL and Valkey; AWS (RDS, ElastiCache) is the reference deployment.
- The CLI stays Python, as a client package under `cli/` talking to the JSON API.
- The rebuild is a straight rebuild, not a strangler: the Python server sits in `legacy/` as a reference until the rebuild reaches parity, then is deleted (done in #54); the last Python commit is tagged `python-final`. New features are built on Laravel only.
- Quality gate: Pint, Larastan at `max`, Pest feature tests against a real PostgreSQL.

## Consequences
- 0.1.0rc2 is abandoned; the first release is the Laravel server.
- About 21k lines of server code and 10k of tests are rewritten; `openapi.json` and `import-bundle.schema.json` are the acceptance contract.
- ADR 0010 holds unchanged: the purge setting is transaction-local, so Octane's long-lived connections cannot leak it.
- Octane workers keep the app booted between requests; request-scoped state (principal, Incident) must never live in singletons.

## Supersedes
0004 (server language; PostgreSQL and the Python CLI are kept)
