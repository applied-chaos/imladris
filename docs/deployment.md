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
| Horizon | `php artisan horizon` | Queue workers (broadcasts and any queued job); run at least one |
| Scheduler | `php artisan schedule:work` | Run exactly one |
| Reverb | `php artisan reverb:start --host=0.0.0.0 --port=8080` | WebSocket server for live updates; not published: the web container proxies websocket upgrades on the app hostname to `reverb:8080` (`REVERB_UPSTREAM_HOST`, `REVERB_UPSTREAM_PORT`, ADR 0026) |

`compose.production.yaml` builds these images from the checkout with throwaway credentials; `compose.yaml` is the development stack (README, Develop). Do not use either as a production template; `deploy/compose.yaml` with `deploy/.env.example` is the deployment example from the published images (walked through in the README).

## Health

The `web` image healthcheck polls `GET /healthz` on port 8080. It returns 200 `{"status": "ok", "checks": {...}}` when PostgreSQL, Valkey and the queue answer, and 503 naming the failing check otherwise.

## Dependencies

- PostgreSQL 17. Required; triggers enforce the append-only audit log, so use a role that can run migrations.
- Valkey 8 (Redis protocol, phpredis). Cache, sessions, queues and Horizon.
- A sign-in provider: an OIDC identity provider, a GitHub OAuth app, or another Socialite driver (ADR 0025).

## Configuration

Set through environment variables (`.env.example` lists them all with local defaults). Generate `APP_KEY` with `php artisan key:generate --show`.

| Variable | Required | Meaning |
| --- | --- | --- |
| `APP_KEY` | yes | `base64:` application key |
| `APP_URL` | yes | Public URL of the web service |
| `TRUSTED_PROXIES` | yes behind a proxy | Addresses of the reverse proxy whose `X-Forwarded-*` headers are trusted (a CIDR such as `10.0.0.0/8`, or `0.0.0.0/0` for any; the image's Caddy reads it too, so `*` does not work); unset, every URL and redirect is built as plain `http` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | yes | PostgreSQL connection |
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `REDIS_DB`, `REDIS_CACHE_DB`, `REDIS_PREFIX` | yes | Valkey connection |
| `SESSION_SECURE_COOKIE` | no | Default `true`; only `false` for plain HTTP development |
| `FILESYSTEM_DISK` | yes, `s3` | Disk for uploaded files; web and the workers run in separate containers, so it must be shared storage (default `local` works only on one host with one container) |
| `AWS_DEFAULT_REGION`, `AWS_BUCKET` | yes with `s3` | Bucket for uploaded files |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_SESSION_TOKEN` | no | Object store credentials; leave the key and secret empty on AWS to use the instance or task role (the SDK's default credential chain) |
| `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT` | no | Endpoint and addressing for S3-compatible stores |
| `AUTH_PROVIDERS` | no | Sign-in providers in order, the first being the primary; default `oidc`. Any of `oidc`, `github`, or another Socialite driver name with a `services.<name>` entry |
| `AUTH_ALLOWLIST`, `AUTH_ADMINS` | yes, one of them | Comma lists of who may sign in; `AUTH_ADMINS` entries are also Admins. `a@b.org` matches an email the provider verified, `github:alice` a username on that provider, `alice` a username on the primary provider. Always apply on top of the entries Admins add in Settings; with none at all nobody can sign in |
| `OIDC_ISSUER`, `OIDC_CLIENT_ID`, `OIDC_CLIENT_SECRET`, `OIDC_REDIRECT_URI` | with `oidc` | Identity provider; redirect is `${APP_URL}/auth/oidc/callback` |
| `OIDC_REQUIRED_AMR`, `OIDC_REQUIRED_ACR` | no | Comma lists; empty (default) means no MFA check. See Multi-factor authentication |
| `OIDC_USERNAME_CLAIM`, `OIDC_GROUPS_CLAIM`, `OIDC_ADMIN_GROUP`, `OIDC_LABEL` | no | Defaults `preferred_username`, `groups`, `imladris-admins`, `your identity provider` (the login button) |
| `GITHUB_CLIENT_ID`, `GITHUB_CLIENT_SECRET`, `GITHUB_REDIRECT_URI` | with `github` | GitHub OAuth app; redirect defaults to `${APP_URL}/auth/github/callback` |
| `GITHUB_BASE_URL`, `GITHUB_API_URL` | no | GitHub Enterprise Server, e.g. `https://github.example.org` and `https://github.example.org/api/v3` |
| `GITLAB_*`, `GOOGLE_*`, `BITBUCKET_*`, `SLACK_*`, `LINKEDIN_*`, `X_*`, `FACEBOOK_*` | with that provider | `<NAME>_CLIENT_ID`, `<NAME>_CLIENT_SECRET`, `<NAME>_REDIRECT_URI` (default `${APP_URL}/auth/<driver>/callback`; LinkedIn's driver is `linkedin-openid`); `GITLAB_HOST` for self-hosted GitLab |
| `PASSPORT_PRIVATE_KEY`, `PASSPORT_PUBLIC_KEY` | yes | Token signing keys (`php artisan passport:keys` prints them; supply the PEM contents) |
| `BROADCAST_CONNECTION` | no | `reverb` (default) |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | yes with `reverb` | Reverb credentials; only the key reaches the browser |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | yes with `reverb` | The address the app (web, Horizon) publishes broadcasts to, as seen from those containers (compose: `reverb`, `8080`, `http`) |
| (browser address) | no | Browsers connect to `APP_URL` (scheme, host, port) at runtime; there is no separate public Reverb setting |
| `LARAVEL_OCTANE_WORKERS` | no | Worker count of the `web` image, default 4 |
| `PHP_UPLOAD_MAX_FILESIZE`, `PHP_POST_MAX_SIZE` | no | Default 72M in the image; keep above the inline threshold |

`APP_ENV=production` and `APP_DEBUG=false` are set in both targets.

## Sign-in providers (ADR 0025)

- **Upgrading from OIDC only**: sign-in is now deny by default. Set `AUTH_ADMINS` (and `AUTH_ALLOWLIST`) before upgrading, or nobody, Admin group members included, gets in. Existing people keep their Principal; the redirect URI `/auth/oidc/callback` is unchanged.
- **Linking**: a person who signs in through a second provider with the same email is linked to their existing Principal only when both providers say the email is verified (OIDC `email_verified: true`, GitHub's verified primary email, Google's `email_verified`). Other drivers never link and never match an email entry, so allow them by `provider:username`. Trust a provider to link only if it verifies emails and never hands an address to someone else.
- **Recheck**: every 15 minutes per person, Imladris refreshes each OIDC identity (an IdP refusal ends everything, as before) and re-reads the allowlist. GitHub and other providers without refresh tokens are rechecked against the allowlist only. Removing a provider from `AUTH_PROVIDERS` ends the sessions it vouched for.
- **Another provider from [SocialiteProviders](https://socialiteproviders.com)**: `composer require socialiteproviders/<name>`, register its listener in `AppServiceProvider::boot()` as its README says (`Event::listen(SocialiteWasCalled::class, ...)`), add a `services.<name>` entry in `config/services.php` with `client_id`, `client_secret` and `redirect` (`/auth/<name>/callback`), optionally a label in `config/signin.php`, then name it in `AUTH_PROVIDERS`. Its emails count as unverified unless you add it to `SocialiteSignIn::VERIFIES_EMAIL` after checking what its `email_verified` means.

## Multi-factor authentication (ADR 0043)

MFA is the identity provider's job. Imladris has no second factor of its own: an installation whose provider does not enforce MFA has none. Turn MFA on for the people who use Imladris in your provider's sign-in policy.

Where your provider reports how someone authenticated, Imladris can refuse a sign-in that lacks proof of it. Set either or both:

- `OIDC_REQUIRED_AMR`: sign-in needs an `amr` (authentication methods) value from this list, for example `mfa,otp,hwk`. Any one is enough.
- `OIDC_REQUIRED_ACR`: sign-in needs the `acr` (assurance level) to be one of this list, using your provider's own values (for example `urn:mfa`).

When both are set, both must be met. The claims are read from the ID token (falling back to the userinfo response). A refused person sees which value the provider has to report, and nothing is written for them. The check runs at sign-in only: the 15-minute recheck uses a refresh token and does not ask again. It applies to OIDC sign-ins; GitHub and other providers report no such claims, so to require MFA everywhere list only `oidc` in `AUTH_PROVIDERS`. Agents never sign in through a browser and are not subject to it.

The linked-GitHub case: when `github` is also in `AUTH_PROVIDERS`, a GitHub sign-in whose verified email matches an existing OIDC person is linked to that person and signs in as them, and the AMR/ACR check does not run for it (GitHub reports neither). That person's MFA is then whatever GitHub enforces for the account, not your OIDC provider's. If that matters, require MFA on the GitHub accounts of those people, or list only `oidc` in `AUTH_PROVIDERS`.
