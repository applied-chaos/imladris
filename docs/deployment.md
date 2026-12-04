# Container image

`ghcr.io/applied-chaos/imladris` (web target) and `ghcr.io/applied-chaos/imladris-cli` (cli target), both linux/amd64 and linux/arm64, built from one `Dockerfile` on `ghcr.io/mintopia/php:8.5`. Both run as the non-root user `imladris` (UID 10001). Tags: `X.Y.Z[-rc.N]`, `X.Y` (non-pre-release), `develop`, `main`, `sha-<short>`; `latest` only for non-pre-release versions. Versions are published by `.github/workflows/release.yml`: a `vX.Y.Z` tag on `main`, a `vX.Y.Z-rc.N` tag on `develop` or `main`, or a manual run on `develop` for a release candidate (`gh workflow run release.yml --ref develop -f version=X.Y.Z-rc.N`).

| Target | Runs | Default command |
| --- | --- | --- |
| `web` | FrankenPHP with Laravel Octane (4 workers, `LARAVEL_OCTANE_WORKERS`) serving the API and web UI on port 8080 | image entrypoint |
| `cli` | Artisan processes | `php artisan horizon` |

The same `cli` image runs every other process by overriding the command:

| Process | Command | Notes |
| --- | --- | --- |
| Migrations | `php artisan migrate --force` | Idempotent; run before starting or upgrading `web` and `horizon` |
| Horizon | `php artisan horizon` | Queue workers (evidence settle and verify, imports, purge, exports, broadcasts); run at least one |
| Scheduler | `php artisan schedule:work` | Run exactly one |
| Reverb | `php artisan reverb:start --host=0.0.0.0 --port=8080` | WebSocket server for live updates; expose it on `REVERB_PORT` and terminate TLS in front of it |

`compose.yaml` is a complete local stack (PostgreSQL 17, Valkey 8, SeaweedFS as S3, migrate, web, horizon, scheduler, reverb) for development, with pinned images and throwaway credentials. Do not use it as a production template; `deploy/compose.yaml` with `deploy/.env.example` is the deployment example from the published images (walked through in the README).

## Health

The `web` image healthcheck polls `GET /healthz` on port 8080. It returns 200 `{"status": "ok", "checks": {...}}` when PostgreSQL, Valkey and the queue answer, and 503 naming the failing check otherwise.

## Dependencies

- PostgreSQL 17. Required; triggers enforce append-only audit and frozen Evidence, so use a role that can run migrations.
- Valkey 8 (Redis protocol, phpredis). Cache, sessions, queues and Horizon.
- S3-compatible object store for Evidence (AWS S3, MinIO, SeaweedFS). Create the bucket first. Set `AWS_USE_PATH_STYLE_ENDPOINT=true` for most self-hosted stores. Browsers upload multipart parts straight to `EVIDENCE_S3_PUBLIC_ENDPOINT` using presigned URLs, so that URL must be reachable by users and the bucket must expose the `ETag` header to them (CORS).
- An OIDC identity provider for sign-in.

## Configuration

Set through environment variables (`.env.example` lists them all with local defaults). Generate `APP_KEY` with `php artisan key:generate --show`.

| Variable | Required | Meaning |
| --- | --- | --- |
| `APP_KEY` | yes | `base64:` application key |
| `APP_URL` | yes | Public URL of the web service |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | yes | PostgreSQL connection |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `REDIS_DB`, `REDIS_CACHE_DB`, `REDIS_PREFIX` | yes | Valkey connection |
| `SESSION_SECURE_COOKIE` | no | Default `true`; only `false` for plain HTTP development |
| `EVIDENCE_DISK` | no | Filesystem disk for Evidence, `s3` in production |
| `AWS_DEFAULT_REGION`, `AWS_BUCKET` | yes with `s3` | Evidence bucket |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_SESSION_TOKEN` | no | Evidence store credentials; leave the key and secret empty on AWS to use the instance or task role (the SDK's default credential chain) |
| `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT` | no | Endpoint and addressing for S3-compatible stores |
| `EVIDENCE_S3_PUBLIC_ENDPOINT` | no | Endpoint put into presigned URLs when users reach the store by another address |
| `EVIDENCE_INLINE_THRESHOLD_BYTES` | no | Largest upload sent through the API; larger ones use multipart (default 64 MiB) |
| `OIDC_ISSUER`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET`, `OIDC_REDIRECT_URI` | yes | Identity provider; redirect is `${APP_URL}/auth/oidc/callback` |
| `OIDC_USERNAME_CLAIM`, `OIDC_GROUPS_CLAIM`, `OIDC_ADMIN_GROUP` | no | Defaults `preferred_username`, `groups`, `imladris-admins` |
| `PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY` | yes | Token signing keys (`php artisan passport:keys` prints them; supply the PEM contents) |
| `BROADCAST_CONNECTION` | no | `reverb` (default) |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | yes with `reverb` | Reverb credentials; only the key reaches the browser |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | yes with `reverb` | The address the app (web, Horizon) publishes broadcasts to, as seen from those containers (compose: `reverb`, `8080`, `http`) |
| `REVERB_PUBLIC_HOST`, `REVERB_PUBLIC_PORT`, `REVERB_PUBLIC_SCHEME` | no | The address browsers connect to, read at runtime and sent to the page (no build-time variables). Each defaults to its `REVERB_` counterpart; compose sets `localhost`, `8081`, `http` |
| `STIX_ORGANISATION` | no | Author name in STIX exports, default `APP_NAME` |
| `LARAVEL_OCTANE_WORKERS` | no | Worker count of the `web` image, default 4 |
| `PHP_UPLOAD_MAX_FILESIZE`, `PHP_POST_MAX_SIZE` | no | Default 72M in the image; keep above the inline threshold |

`APP_ENV=production` and `APP_DEBUG=false` are set in both targets.
