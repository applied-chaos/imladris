# imladris

## Agent skills

### Issue tracker

Issues live in GitHub Issues on applied-chaos/imladris (gh CLI). See `docs/agents/issue-tracker.md`.

### Triage labels

Default five labels: needs-triage, needs-info, ready-for-agent, ready-for-human, wontfix. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: root `GLOSSARY.md`, ADRs in `docs/decisions/`. See `docs/agents/domain.md`.

## Layout

- Repo root: the Laravel app (PHP 8.5, Octane on FrankenPHP, Inertia + Vue with TypeScript strict).
- `cli/`: the Python CLI, its own package (`uv`), tests in `cli/tests`.
- `legacy/`: the old Python server and React app, read-only parity reference until the rebuild reaches parity (ADR 0012). Do not change it; its tests are not part of the gate. The CLI tests import it as their test server (`cli/pyproject.toml`).
- Tag `python-final` marks the last Python-only commit.

## Quality gate

One command, from the repo root: `make check`. It runs, in order:

1. Pint (`--test`), Larastan at `max`, Pest (feature tests on real PostgreSQL and Valkey), all inside the `ghcr.io/mintopia/php:8.5-cli` image.
2. `check-generated`: regenerates `openapi.json` (Scramble) and `resources/js/types/generated.d.ts` (laravel-data + typescript-transformer) and fails if the committed copy differs. Fix with `make gen` and commit.
3. Biome, `vue-tsc`, Vitest and `vite build` on the host (Node 22).
4. The CLI: `ruff format --check`, `ruff check`, `mypy`, `pytest` in `cli/` (testcontainers needs Docker).

Part targets: `make php-check`, `make js-check`, `make cli-check`, `make check-generated`, `make gen`, `make fmt`. CI (`.github/workflows/ci.yml`) runs `make check`.

Wayfinder output (`resources/js/{actions,routes,wayfinder}`) is generated and gitignored; `make gen` and `make check` produce it. API shapes are `spatie/laravel-data` classes with `#[TypeScript]`; document them on a controller with `#[Response(status, description, type: 'ClassName')]`. `app/OpenApi/DataToSchema.php` renders Data objects for Scramble (scalar, enum and nested Data properties; extend it when a Data object needs more).

### Service settings

Tests use real PostgreSQL and Valkey, configured only by environment variables (defaults in `Makefile` and `phpunit.xml`):

| Variable | Default |
| --- | --- |
| `DB_HOST`, `DB_PORT` | `127.0.0.1`, `5432` |
| `DB_DATABASE` | `imladris_test` (created if missing by `bin/ensure-database.php`) |
| `DB_USERNAME`, `DB_PASSWORD` | `imladris`, `imladris` |
| `REDIS_HOST`, `REDIS_PORT` | `127.0.0.1`, `6379` |
| `REDIS_DB` | `0` |
| `REDIS_PREFIX` | `imladris-test:` |

Parallel worktrees must not share a database or Valkey index. Per worktree `t<N>` against the shared test services, export before running anything:

```sh
export DB_PORT=55432 DB_DATABASE=imladris_t<N> REDIS_PORT=56379 REDIS_DB=$((N % 16))
make check
```

Run a single PHP tool the same way the gate does, for example `make php-check`, or `docker run --rm --network host --user $(id -u):$(id -g) -e HOME=/tmp -v $(command -v composer):/usr/local/bin/composer:ro -v "$PWD":/app -w /app ghcr.io/mintopia/php:8.5-cli vendor/bin/pest --filter Health` (add `-e DB_PORT -e DB_DATABASE -e REDIS_PORT -e REDIS_DB`).

## Runtime

- `docker build --target web .` is Octane on FrankenPHP (explicit `LARAVEL_OCTANE_WORKERS`, `PUID`/`PGID` 10001, healthcheck on `/healthz`). `--target cli` is the 8.5-cli image for Horizon, the scheduler, Reverb and migrations.
- `docker compose up` is the local stack: PostgreSQL, Valkey, MinIO, migrate, web, Horizon, scheduler, Reverb. Ports: `WEB_PORT` (8080), `REVERB_PORT` (8081), `MINIO_PORT` (9000), `MINIO_CONSOLE_PORT` (9001).
- `/healthz` is outside the `web` middleware group on purpose: it must answer 503 JSON when Valkey (sessions) is down. Octane keeps the app booted, so never keep request-scoped state in singletons (ADR 0012).

## Auth (ADR 0014)

- Browser: Socialite generic OIDC (`App\Auth\OidcProvider`, settings in `config/oidc.php`), Laravel session in Valkey. `EnforceSessionPolicy` ends sessions at 24 hours absolute. `RecheckGroups` re-reads claims (groups, Admin) through the refresh token stored on the Principal at most every 15 minutes, once per principal, for browser sessions and bearer requests alike (`RecheckBearerPrincipal`); a refusal revokes the principal's Passport tokens, an IdP outage rejects the request without revoking. Idle expiry is `session.lifetime` (720).
- API: put routes behind the `principal` middleware (`AuthenticatePrincipal`). A bearer token means Passport, stateless, no CSRF; otherwise session cookie plus CSRF. Authors are `App\Models\Principal` (uuid keys, so Passport `user_id` columns are uuid).
- CLI: Passport device grant with the fixed public client `App\Auth\CliClient::ID` (seeded by migration). `DELETE /api/token` revokes the calling token and its refresh token.
- Tests: `Tests\Support\FakeIdentityProvider` fakes the IdP over `Http::fake`; `BrowserSession` and `DeviceLogin` drive the real flows. Passport test keys are generated in `TestCase`; production sets `PASSPORT_PRIVATE_KEY`/`PASSPORT_PUBLIC_KEY`.
