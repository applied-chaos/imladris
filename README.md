# imladris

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
- three public HTTPS names behind a reverse proxy: the app, Reverb for live updates and, when you use the bundled object store, S3 for large Evidence uploads.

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
REVERB_PUBLIC_HOST=ws.imladris.example.org
REVERB_PUBLIC_PORT=443
REVERB_PUBLIC_SCHEME=https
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

`migrate` runs first and exits; web, Horizon, the scheduler and Reverb start once it succeeds. Ports bind to `127.0.0.1` (change `BIND_ADDRESS` to expose them elsewhere).

### 4. Put TLS in front

Any reverse proxy works. With [Caddy](https://caddyserver.com) on the same host, which obtains certificates itself:

```caddyfile
imladris.example.org {
    reverse_proxy 127.0.0.1:8080
}

ws.imladris.example.org {
    reverse_proxy 127.0.0.1:8081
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

### Without Compose

Run the same images on any container platform. Use the web image for the app, and the cli image with these commands:

| Process | Command | Run |
| --- | --- | --- |
| Migrations | `php artisan migrate --force` | Once before each start or upgrade |
| Horizon | `php artisan horizon` | At least one |
| Scheduler | `php artisan schedule:work` | Exactly one |
| Reverb | `php artisan reverb:start --host=0.0.0.0 --port=8080` | One, behind TLS |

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

[compose.yaml](compose.yaml) at the repository root is a local stack that builds from source and uses throwaway credentials:

```sh
docker compose up --build
```

The quality gate is one command, which needs Docker, Node 22 and [uv](https://docs.astral.sh/uv/):

```sh
make check
```

[AGENTS.md](AGENTS.md) describes the code layout, conventions and the record model.

## Releases

Versions follow [semver](https://semver.org).

- **Stable:** a `vX.Y.Z` tag on `main` publishes `X.Y.Z`, `X.Y` and `latest`.
- **Release candidate:** a `vX.Y.Z-rc.N` tag on `develop` or `main` publishes `X.Y.Z-rc.N`. To cut one from `develop` on demand:

```sh
gh workflow run release.yml --ref develop -f version=X.Y.Z-rc.N
```

Every release runs the full check, publishes both images, and creates a GitHub Release with the CLI wheel and sdist attached.
