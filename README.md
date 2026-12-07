# Imladris

A self-hosted, multi-user record of an IT security Incident in which every conclusion can be traced to the Evidence that supports it.

Analysts record Observations (hosts, addresses, accounts, files), upload hashed and immutable Evidence, and state Findings, Relationships and Verdicts as claims with Citations. A Finding is Supported only when every citation chain ends in Evidence, Agent output waits for human review, and the Incident Report footnotes every statement. Exports cover Timelines (CSV, JSON, PDF, STIX), the Incident Report (Markdown, PDF), STIX 2.1 bundles and Import Bundles, all within an Export Ceiling for TLP.

It is not a SOC console: there is no alert queue or automatic feed. Data enters by hand, by Import Bundle (with client-side parsers for EVTX, Linux logs and CSV) or from Agents such as the Enrichment Agent.

| Part | What it is |
| --- | --- |
| Web app | Laravel (PHP 8.5, Octane on FrankenPHP) with an Inertia + Vue UI and a JSON API |
| Workers | Horizon queues, the scheduler and Reverb for live updates |
| CLI | `imladris`, a Python client for the API, parsers and the Enrichment Agent |

The domain language is in [GLOSSARY.md](GLOSSARY.md) and the decisions behind it in [docs/decisions](docs/decisions).

## Deploy with Docker Compose

Each release publishes two images for linux/amd64 and linux/arm64:

- `ghcr.io/applied-chaos/imladris:<version>`, the web app on port 8080;
- `ghcr.io/applied-chaos/imladris-cli:<version>`, which runs migrations, Horizon, the scheduler and Reverb.

The CLI is attached to the same [GitHub Release](https://github.com/applied-chaos/imladris/releases).

You need:

- Docker with Compose v2;
- an OpenID Connect identity provider (Keycloak, Authentik, Entra ID and so on);
- two public HTTPS names behind a reverse proxy: the app (which also carries the websockets for live updates) and, when you use the bundled object store, S3 for large Evidence uploads.

[deploy/compose.yaml](deploy/compose.yaml) runs the whole stack: PostgreSQL 17, Valkey 8, migrations, web, Horizon, the scheduler, Reverb, and optionally SeaweedFS as the S3 store.

### 1. Get the files

```sh
mkdir imladris && cd imladris
curl -fsSLO https://raw.githubusercontent.com/applied-chaos/imladris/develop/deploy/compose.yaml
curl -fsSL -o .env https://raw.githubusercontent.com/applied-chaos/imladris/develop/deploy/.env.example
```

### 2. Fill in `.env`

[deploy/.env.example](deploy/.env.example) documents each setting. Replace every `CHANGE_ME`.

```sh
# Application key
docker run --rm ghcr.io/applied-chaos/imladris-cli:0.2.0-rc.3 php artisan key:generate --show

# API token signing keys, pasted into PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY
openssl genrsa -out passport-private.key 4096
openssl rsa -in passport-private.key -pubout -out passport-public.key
awk 'NF {printf "%s\\n", $0}' passport-private.key
awk 'NF {printf "%s\\n", $0}' passport-public.key

# Passwords and secrets for DB_PASSWORD, REDIS_PASSWORD, AWS_SECRET_ACCESS_KEY, REVERB_APP_KEY, REVERB_APP_SECRET
openssl rand -hex 24
```

The settings that most deployments change:

```dotenv
IMLADRIS_VERSION=0.2.0-rc.3
APP_URL=https://imladris.example.org
APP_KEY=base64:...

AUTH_PROVIDERS=oidc,github
AUTH_ADMINS=you@example.org
AUTH_ALLOWLIST=

OIDC_ISSUER=https://id.example.org/realms/main
OIDC_CLIENT_ID=imladris
OIDC_CLIENT_SECRET=...
OIDC_REDIRECT_URI=https://imladris.example.org/auth/oidc/callback
OIDC_ADMIN_GROUP=imladris-admins

GITHUB_CLIENT_ID=...
GITHUB_CLIENT_SECRET=...

EVIDENCE_S3_PUBLIC_ENDPOINT=https://s3.imladris.example.org
```

People sign in through the providers in `AUTH_PROVIDERS` (the first is the primary): your OpenID Connect provider, GitHub, or any other [Socialite](https://laravel.com/docs/socialite) driver. Use only the ones you need. In your identity provider, register `OIDC_REDIRECT_URI` as the client's redirect URI and put a `groups` claim in the ID token. For GitHub, create an OAuth app whose callback URL is `${APP_URL}/auth/github/callback`.

Sign-in is deny by default: only people on the allowlist get in. `AUTH_ADMINS` and `AUTH_ALLOWLIST` (comma lists) always apply; Admins add more under Settings, Sign-in allowlist. An entry is an email (`you@example.org`, matched only when the provider says the email is verified), a username on one provider (`github:alice`) or a username on the primary provider (`alice`). Someone who signs in through two providers with the same verified email is one person. Removing an entry ends that person's sessions and CLI tokens within 15 minutes. Admins (from `AUTH_ADMINS`, an entry with the Admin flag, or for OIDC sign-ins `OIDC_ADMIN_GROUP`) can change system settings but get no automatic access to Incidents. See [ADR 0025](docs/decisions/0025-sign-in-providers-and-allowlist.md).

To keep Evidence in AWS S3 or another S3-compatible store instead of the bundled SeaweedFS, set `AWS_*` to that store (on AWS, leave `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` empty to use the instance or task role), point `EVIDENCE_S3_PUBLIC_ENDPOINT` at it, and leave out `--profile s3`. Browsers upload large files straight to the store with presigned URLs, so its CORS policy must allow `PUT` from `APP_URL` and expose the `ETag` header.

### 3. Start it

```sh
docker compose --profile s3 up -d --wait
curl -s http://127.0.0.1:8080/healthz
# {"status":"ok","checks":{"database":"ok","valkey":"ok","queue":"ok"}}
```

`migrate` runs first and exits; web, Horizon, the scheduler and Reverb start once it succeeds. Web (and S3 when bundled) bind to `127.0.0.1` (change `BIND_ADDRESS` to expose them elsewhere); Reverb publishes no port.

### 4. Put TLS in front

Any reverse proxy works; it must pass websocket upgrades on the app hostname (Caddy does by default, nginx needs the `Upgrade` and `Connection` headers and a long `proxy_read_timeout`). With [Caddy](https://caddyserver.com) on the same host, which obtains certificates itself:

```caddyfile
imladris.example.org {
    reverse_proxy 127.0.0.1:8080
}

s3.imladris.example.org {
    reverse_proxy 127.0.0.1:8333
}
```

Open `APP_URL`, sign in as the person named in `AUTH_ADMINS` and create the first Incident.

### 5. Load Reference Data

ATT&CK techniques and known-exploited CVEs come from public sources. Load them once, and again whenever you want the latest (a rerun only changes what changed), as a Lead or Admin:

```sh
docker compose exec horizon php artisan reference-data:import attack --as=alice   # MITRE ATT&CK Enterprise
docker compose exec horizon php artisan reference-data:import kev --as=alice      # CISA Known Exploited Vulnerabilities
```

Without internet access, download the files elsewhere and pass `--file=PATH` (any other STIX 2.1 bundle loads with `reference-data:import stix --file=PATH`). From a workstation the CLI does the same: `imladris parse kev known_exploited_vulnerabilities.json -o kev.json`, then `imladris reference-data import kev.json`.

### Upgrade

Read the release notes, set `IMLADRIS_VERSION` to the new version, then:

```sh
docker compose --profile s3 pull
docker compose --profile s3 up -d --wait
```

Migrations run before the new web and worker containers start. Back up the `postgres` and `s3` volumes (or your external store) first. Audit rows and Evidence are append-only, so you restore from backups, not by editing data.

Incidents that recorded an Event's basis as `basis:<value>` Tags (or `actor-unconfirmed`) before ADR 0040 can move them into the Event fields, as audited edits by a named person: `docker compose exec horizon php artisan events:fields-from-tags INC-0001 --as=USERNAME`. The Tags stay for you to remove.

### Without Compose

Run the same images on any container platform. Use the web image for the app, and the cli image with these commands:

| Process | Command | Run |
| --- | --- | --- |
| Migrations | `php artisan migrate --force` | Once before each start or upgrade |
| Horizon | `php artisan horizon` | At least one |
| Scheduler | `php artisan schedule:work` | Exactly one |
| Reverb | `php artisan reverb:start --host=0.0.0.0 --port=8080` | One; the web container proxies websocket upgrades to `reverb:8080` (set `REVERB_UPSTREAM_HOST` and `REVERB_UPSTREAM_PORT` if it lives elsewhere) |

[docs/deployment.md](docs/deployment.md) lists every environment variable, the health check and the image tags.

## The CLI

The `imladris` CLI talks to the JSON API. It converts EVTX, Linux log and CSV files into Import Bundles, pushes them, and runs the Enrichment Agent. It needs Python 3.13 and installs from the wheel on each [release](https://github.com/applied-chaos/imladris/releases):

```sh
uv tool install https://github.com/applied-chaos/imladris/releases/download/v0.2.0-rc.3/imladris-0.2.0rc3-py3-none-any.whl
imladris --version
imladris login --url https://imladris.example.org   # device login through your identity provider
imladris incidents list
```

Agents use a token minted for one Incident (`IMLADRIS_URL` and `IMLADRIS_TOKEN` in the environment). Run `imladris --help` for every command.

For AI agents driving the CLI, [`skills/imladris`](skills/imladris/SKILL.md) is an Agent Skill covering the record model, Citations and Support, and the working loop. Copy the folder into the agent's skills directory (for Claude Code, `~/.claude/skills/imladris`).

## Develop

### Prerequisites

- Docker with Compose v2 (the dev stack, and PHP tooling for `make check`);
- Node 22 and npm (Biome, `vue-tsc`, Vitest and `vite build` run on the host in `make check`);
- [uv](https://docs.astral.sh/uv/) and Python 3.13 for the CLI in `cli/`;
- `composer` on the host `PATH` (the PHP tooling containers mount it).

### Two compose files

[compose.yaml](compose.yaml) is the development stack. It follows the model of the musicparty project: one develop image (`docker/develop/Dockerfile`, FrankenPHP in classic non-worker mode plus Node and Composer) with the checkout bind-mounted at `/app`, so PHP edits show on the next request and Vite gives HMR, with no rebuild. Files the containers write belong to you (`docker/hooks/01-app-owner` runs them as the owner of the checkout). It replaces the old root stack, because `docker compose up` is what you run all day.

[compose.production.yaml](compose.production.yaml) is the previous root stack: it builds the real `web` and `cli` images from the checkout (Octane workers, no bind mount) with throwaway credentials. Use it to check a change to the `Dockerfile` or the images: `docker compose -f compose.production.yaml up -d --build --wait`. Dev uses classic mode, so request-scoped state leaking between requests (ADR 0012) only shows up under the production stack or in Pest.

### First-time setup

```sh
git clone https://github.com/applied-chaos/imladris && cd imladris
mkdir -p node_modules            # so Docker does not create the mount point as root
docker compose run --rm composer install
docker compose run --rm npm ci
docker compose run --rm artisan typescript:transform
docker compose run --rm artisan wayfinder:generate --skip-database
docker compose run --rm artisan passport:keys
docker compose up -d --wait      # PostgreSQL, Valkey, S3, migrate, web, Horizon, scheduler, Reverb
docker compose run --rm artisan dev:seed
docker compose up -d vite
```

No `.env` file is needed: the stack carries throwaway credentials and a local `APP_KEY`. Compose reads a `.env` beside `compose.yaml` only for the settings it interpolates (`WEB_PORT`, `VITE_PORT`, `S3_PORT`, `AUTH_*`, `OIDC_*`, `GITHUB_*`); copy `.env.example` there to change them. `npm ci` installs into a Docker volume (the image is Alpine, so a host `node_modules` would hold the wrong binaries); the host's own `node_modules`, created by `make check`, is separate.

Sign in without an identity provider: with `APP_ENV=local`, `dev:seed` creates people, Incidents and an Agent token, and `/dev/login/<username>` signs you in as one of them: `j.okafor` (Lead), `m.arden`, `s.patel`, `r.chen`, `k.mensah`; add `?admin=1` for Admin. To use a real provider, set `AUTH_PROVIDERS`, `AUTH_ADMINS` and the `OIDC_*` or `GITHUB_*` values in that `.env` (ADR 0025).

Get back to an earlier state with dev snapshots (local only, ADR 0027): one is taken before every Import, `artisan dev:snapshot [label] [--pin]` takes one by hand, `dev:snapshot:list` lists them, `dev:restore <id>` replaces the whole database with one, and `/dev/snapshots` does the same for an Admin. The newest 10 unpinned are kept; Evidence objects in S3 and sessions are not restored.

### Where things are

| What | Address |
| --- | --- |
| App | http://localhost:8080 (`WEB_PORT`) |
| Vite dev server and HMR | http://localhost:5173 (`VITE_PORT`) |
| Reverb websockets | on the app: `ws://localhost:8080/app/imladris-local-key` (the web container proxies upgrades, ADR 0026) |
| Horizon dashboard | http://localhost:8080/horizon (local environment only) |
| S3 (SeaweedFS) | http://localhost:8333 (`S3_PORT`), key `imladris`, secret `imladris-local-secret`, bucket `imladris-evidence` |

### Start and stop

```sh
docker compose up -d --wait         # start (add `vite` for the front end: docker compose up -d vite)
docker compose logs -f web horizon  # watch
docker compose down                 # stop, keep data
docker compose down -v              # stop and delete the database, Valkey, S3 and node_modules volumes
```

### Day to day

Tool containers run one-off commands as you, with the same environment as the app:

```sh
docker compose run --rm artisan migrate            # any artisan command
docker compose run --rm artisan reference-data:import kev --as=j.okafor
docker compose run --rm composer require some/package
docker compose run --rm npm run lint               # also: npm test, npm run typecheck
docker compose run --rm shell                      # a shell in the develop image
docker compose exec --user "$(id -u):$(id -g)" web php artisan about
```

Use `exec --user` for anything in a running container: `exec` skips the entrypoint and would otherwise run as root and leave root-owned files in the checkout. The CLI is a separate Python package: `cd cli && uv run imladris --help`, with `imladris login --url http://localhost:8080` to point it at the dev stack.

After changing a Data class, a route or an API response shape, run `make gen`; it regenerates `openapi.json`, `resources/js/types/generated.d.ts` and the Wayfinder output (commit the first two). `make fmt` runs Pint, Biome and Ruff over everything.

Reference Data (ATT&CK, KEV) is empty on a new stack. Load it once as a Lead or Admin:

```sh
docker compose run --rm artisan reference-data:import attack --as=j.okafor
docker compose run --rm artisan reference-data:import kev --as=j.okafor
```

### Quality gate

```sh
make check
```

It runs Pint, Larastan and Pest in a PHP container against real PostgreSQL and Valkey, `check-generated`, the JavaScript checks on the host and the CLI checks, in that order. Pest runs in parallel (`PEST_PROCESSES`, default 4), each worker on its own database `<DB_DATABASE>_test_<n>`. The parts: `make php-check`, `make check-rest`, `make js-check`, `make cli-check`, `make release-check`, `make check-generated`. The tests use a separate database and Valkey index from the dev stack, set only by environment variables (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `REDIS_HOST`, `REDIS_PORT`, `REDIS_DB`, `REDIS_PREFIX`; defaults in the `Makefile` and [AGENTS.md](AGENTS.md)). They need a PostgreSQL and a Valkey you can reach (defaults `127.0.0.1:5432` and `6379`); `make check` never touches the dev stack.

### Parallel worktrees

Give each worktree its own compose project, ports, database and Valkey index so stacks and tests do not collide:

```sh
git worktree add ../imladris-t2 -b feat/thing
cd ../imladris-t2
export WEB_PORT=18080 S3_PORT=18333 VITE_PORT=18173      # unique per worktree
docker compose -p imladris-t2 run --rm composer install  # the same -p on every command
docker compose -p imladris-t2 up -d --wait
docker compose -p imladris-t2 down -v                    # when finished
export DB_PORT=55432 DB_DATABASE=imladris_t2 REDIS_PORT=56379 REDIS_DB=2   # before make check
```

### Troubleshooting

- `Invalid key supplied` from Passport: run `docker compose run --rm artisan passport:keys` (first-time setup).
- Wayfinder or `@/types/generated` imports missing, or `vue-tsc` fails after a pull: run the `typescript:transform` and `wayfinder:generate` commands from setup, or `make gen`.
- `docker compose run --rm npm ci` fails with permission errors, or `node_modules` is owned by root: remove it, `mkdir -p node_modules`, and run it again (the mount point must exist before the first `up`).
- Root-owned files in the checkout: something ran with `exec` without `--user`, or a tool container without its profile service; `sudo chown -R "$(id -u):$(id -g)" .`.
- The browser cannot load Vite assets: `docker compose up -d vite`, and check `public/hot` names the same `VITE_PORT` that is published.
- Host port in use: set `WEB_PORT`, `VITE_PORT` and `S3_PORT` (shell or `.env`).
- A PHP edit does not show: Octane workers are not used in dev; check you are on `compose.yaml`, not `compose.production.yaml`.

[AGENTS.md](AGENTS.md) describes the code layout, conventions and the record model.

## Releases

Versions follow [semver](https://semver.org).

- **Stable:** a `vX.Y.Z` tag on `main` publishes `X.Y.Z`, `X.Y` and `latest`.
- **Release candidate:** a `vX.Y.Z-rc.N` tag on `develop` or `main` publishes `X.Y.Z-rc.N`. To cut one from `develop` on demand:

```sh
gh workflow run release.yml --ref develop -f version=X.Y.Z-rc.N
```

Every release runs the full check, publishes both images, and creates a GitHub Release with the CLI wheel and sdist attached.
