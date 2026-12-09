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
- `cli/`: the Python CLI, its own package (`uv`), tests in `cli/tests`. Contract tests script the API with `cli/tests/cli_server.py` (`Server(*replies)`, subclass with `prefix` for a command group); do not copy it into a test file.
- Tag `python-final` marks the last Python-only commit; the old Python server and React app (`legacy/`) were deleted after parity (ADR 0012) and live only at that tag. Tag `stix-final` marks the last commit of the STIX-era domain model (Incidents, Evidence, Observations, Findings and the rest); it was removed for the OCSF-native redesign, so do not map old concepts onto new work.
- `skills/imladris/`: the Agent Skill for driving the CLI. A CLI change that renames a command, flag or rule it names updates it in the same change.
- CLI tests all run against scripted API replies (`httpx.MockTransport`) that follow the Laravel contract; there is no server in the CLI suite.

## Quality gate

One command, from the repo root: `make check`. It runs, in order:

1. Pint (`--test`), Larastan at `max`, Pest (feature tests on real PostgreSQL and Valkey, `--parallel`, `PEST_PROCESSES` workers, default 4), all inside the `ghcr.io/mintopia/php:8.5-cli` image. Each worker gets its own database (`<DB_DATABASE>_test_<n>`, made by Laravel) and Valkey prefix (`tests/Pest.php`), and loads only some test files: a helper or constant used by more than one test file goes in `tests/Support/functions.php`, never in a test file.
2. `check-generated`: regenerates `openapi.json` (Scramble) and `resources/js/types/generated.d.ts` (laravel-data + typescript-transformer) and fails if the committed copy differs. Fix with `make gen` and commit.
3. Biome, `vue-tsc`, Vitest and `vite build` on the host (Node 22).
4. The CLI: `ruff format --check`, `ruff check`, `mypy`, `pytest` in `cli/`.

Part targets: `make php-check` (`php-lint` plus `php-test`), `make check-rest` (everything but Pest), `make js-check`, `make cli-check`, `make release-check`, `make check-generated`, `make gen`, `make fmt`.

### CI and releases

- `check.yml` (reusable) runs `make check` as parallel jobs: `php-test` in three shards (`PEST_ARGS=--shard=N/3`) and `check-rest`. `ci.yml` calls it on pull requests and pushes to `develop` and `main`; pull requests also build both image targets without pushing, pushes publish `develop`/`main`/`sha-<short>` images.
- `release.yml` publishes a semver version: push a tag `vX.Y.Z` on a `main` commit, or `vX.Y.Z-rc.N` on `develop` or `main`. To cut a release candidate on demand, run it by hand on `develop` (`gh workflow run release.yml --ref develop -f version=X.Y.Z-rc.N`); it pushes the tag only after the check and images succeed. When a push to `develop` or `main` already ran CI on the commit, the release waits for that run and, if it passed, skips its own check and tags CI's `sha-<short>` images instead of rebuilding them; otherwise it checks and builds itself. `.github/scripts/release_version.py` holds the rules (semver, rc only as pre-release, stable from `main`, newer than every existing tag on manual runs); its tests run in `make release-check`. Each release gets a GitHub Release (pre-release for rc) with generated notes, and the CLI wheel and sdist attached: the `cli` job stamps `cli/pyproject.toml` with the release version in PEP 440 form (`X.Y.Z-rc.N` becomes `X.Y.ZrcN`) before building, and checks that `imladris --version` prints it. Bump `cli/pyproject.toml` (and `uv lock`) to the version being released so the repository matches.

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
- `compose.yaml` is the development stack (develop image from `docker/develop/Dockerfile`, checkout bind-mounted, classic FrankenPHP so PHP edits need no restart, Vite on `VITE_PORT`, tool profiles `composer`, `npm`, `artisan`, `shell`); `compose.production.yaml` builds the real `web` and `cli` images from source. Setup, ports, day-to-day commands and troubleshooting are in the README Develop section; keep them there, not here.
- Websockets use the app hostname (ADR 0026): `docker/hooks/05-reverb-proxy` (in the `web` target) sends upgrade requests to `reverb:8080`, and the browser's Reverb address comes from `APP_URL` (`ReverbClientData`); there are no `REVERB_PUBLIC_*` settings and no published Reverb port.
- Worktree stacks (agent notes): use a unique `docker compose -p imladris-<name>` on every command plus unique `WEB_PORT`, `S3_PORT`, `VITE_PORT` (the host ports 8080 and others may be taken), run commands in a running container with `exec --user "$(id -u):$(id -g)"`, and finish with `docker compose -p <name> --profile vite down -v` and `docker rmi imladris-develop` if you built it. Keep at most one stack up; the test services in Service settings are shared and need no stack.
- `/healthz` is outside the `web` middleware group on purpose: it must answer 503 JSON when Valkey (sessions) is down. Octane keeps the app booted, so never keep request-scoped state in singletons (ADR 0012).

## Web layer (Inertia pages, ADR 0012, 0013)

- **Routes and controllers**: `routes/web/<area>.php` (all behind `auth:web` and `authorise`), `app/Http/Controllers/Web/<Area>/`; API routes in `routes/api.php` behind `principal` and `authorise`. Name controllers for what they do (`AllowlistController`, `AccountSettingsController`), never `IndexController`. Access rules are attributes on the controller method (`#[RequiresAdmin]`, any `App\Http\Access\AccessRequirement`); the `authorise` middleware runs them before FormRequest validation, so a caller without access gets 403, never 422. Controllers stay thin.
- **Data and types**: API and page shapes are `spatie/laravel-data` classes in `app/Data` with `#[TypeScript]`; `make gen` writes `resources/js/types/generated.d.ts` and `openapi.json`. Data carries enums, never strings the TypeScript cannot narrow.
- **Shared props** (`HandleInertiaRequests`): `auth.user` (`PrincipalData`) and `reverb` (`ReverbClientData`, null when live updates are off).
- **Pages**: `/` (`Home`, signed in), `/incidents` and `/incidents/{incident}` (`Incidents/Workspace`: tree, grants, create forms), `/account`, `/settings` (redirects to `/settings/allowlist`, Admin). Pages use `layouts/GlobalLayout.vue`; top-bar links are `lib/nav.ts`. Generic components live in `resources/js/components/ui`.
- **Dev only**: `routes/dev.php` (`/dev/login/{username}`, creates the person if needed, `?admin=1`, `?to=/path`) runs only when `APP_ENV=local` (checked in the route file and the controller).

## API v1 seams (ADR 0044)

- **Routes**: everything in `routes/api.php` is served under `/api/v1` (`apiPrefix`). Write routes go in the group with middleware `['principal', 'authorise', 'idempotent', 'schema']` in that order; read-only or auth-only routes (`/me`, `DELETE /token`) go in the group without the last two. UI JSON calls use `lib/api.ts` and the CLI uses `Api` in `cli/client.py`; both add `schema_version` for you.
- **`schema_version`** (`SchemaVersion`, middleware `schema`): every non-GET request states it in the body (DELETE: query). Missing is 422 `schema_version.required`, unknown 422 `schema_version.unsupported`. A breaking change bumps `SchemaVersion::CURRENT` and keeps old values in `SUPPORTED`. `Tests\Support\Api` adds it unless the data already has the key (pass `'schema_version' => null` to test its absence).
- **Idempotency** (middleware `idempotent`, `IdempotencyKey`): `Idempotency-Key` on a write runs it once per (Principal, key); the same request replays the stored response with `Idempotent-Replayed: true`, a different one is 409 `idempotency.conflict`, one still running 409 `idempotency.in_progress`. 5xx is not stored; keys are prunable after 7 days (`model:prune`). `idempotent:required` makes the header mandatory for a route; ADR 0044 wants that for Agent Principals, so wire it when they exist. Tests: `Api::as($p)->idempotent('key')`.
- **Errors** (`ApiErrors`, `ErrorData`): every `/api/*` error is `{message, code, errors?}`; `errors` is `field => [messages]` on a 422. Throw `ApiException($status, 'area.reason', $message, $fields)` from anywhere; never build an error body by hand. Codes: `validation.failed`, `auth.unauthenticated`, `auth.forbidden`, `not_found`, `version.stale` (409 `Stale*`, which carry `code`), plus the ones above.
- **UUIDv7 and display references** (`App\References`): records use `HasUuids` (Laravel's UUIDv7). Add `ReferenceColumn::add($table)` to the table and `HasDisplayReference` plus `referenceType()` (a `ReferenceType` case: `INC`, `EVD`, `OBS`, `AST`) to the model. `$model->reference` is `INC-1`; route binding (`{incident}`, no `whereUuid`) and `Model::findByIdOrReference()` accept the UUID or the reference, and a reference of another type never matches. For an id in a request body use `findByIdOrReference()` after validating it as a string. Add a `ReferenceType` case for each new type.
- **Pagination** (`CursorPage::of($orderedQuery, $request, $map)`): `?limit=` (1 to 200, default 50) and `?cursor=` in, `{data, next_cursor}` out; order by a unique key last (`->orderBy('id')`). A bad cursor is 422 `cursor.invalid`.

## Incidents and access (ADR 0043)

- **Model** (`App\Incidents`): `Incident` (Record, `INC-n`, `parent_id` set at creation and never changed, any depth), `RoleGrant` (Record: incident, principal, `Role`; unique per live (incident, principal, role)), `Role` and `Capability` enums, `CapabilityMatrix`, `Standing`, `Workspace` (page props). A grant applies to the Incident and every descendant; a Principal may hold several Roles. Administrators are global: they see every Incident, grant any Role (only they grant Reviewer, themselves included) and create top-level Incidents, but hold no investigation Capability without a grant (`CapabilityMatrix::forAdministrator()`).
- **The matrix is one file**, `app/Incidents/CapabilityMatrix.php`. Add a Capability: add a case to `Capability` (value `area.verb`), then name it in the `forRole()` list of each Role that holds it; `make gen` updates the TypeScript. Add a Role: add a case to `Role`; every `match` in the matrix and `roleLabels` in `resources/js/lib/incidents.ts` stops compiling until it has an arm (no migration: `role_grants.role` has no CHECK). `CapabilityMatrixTest` fails if a Capability is held by no Role, or an Agent-holdable Role can review.
- **Gate a route** with `#[RequiresCapability(Capability::X)]` on the controller method, route parameter `{incident}` (UUID or `INC-n`). It runs in `authorise`, before validation, so no capability is 403, never 422; an Incident that does not exist is 403 too (a reference cannot be probed). Declare the parameter `string $incident` (a typed `Incident` would 404 in route binding before the attribute runs) and read the authorised model with `$this->incident($request)`. The Incident must come from the route, never the body: for a child resource put it under `/incidents/{incident}/...`. Body-dependent rules (Reviewer needs an Administrator) are checked in the controller after validation.
- **Lists** filter with `Incident::query()->visibleTo($principal)`; show per-Incident abilities with `Standing::of($principal)` (build once per request: `roles($incident)`, `capabilities($incident)`, `can()`); `IncidentData` carries `roles` and `capabilities` for the UI.
- **Tests**: `Tests\Support\Incidents`: `create($title, $parent)`, `grant($principal, $incident, Role::X)`, `holding(Role::X, $incident)` (a new person with the Role). Assert 403-before-422 for every gated route (`AccessBeforeValidationTest`).
- **Agents** (#129): `Principal::isAgent()` is false until the Principal kind exists; `GrantRoleRequest` already refuses a Role an Agent may not hold (`CapabilityMatrix::agentMayHold`).
- API `/api/v1/incidents` (list, create top-level), `/incidents/{incident}` (show), `/incidents/{incident}/sub-incidents`, `/incidents/{incident}/grants` (list, add, `DELETE .../{grant}?version=`, 409 `StaleRoleGrant`); CLI `incident`; skill section "Incidents".

## Evidence intake (ADR 0042)

- **Model** (`App\Evidence`): `EvidenceItem` (`EVD-n`, one acquisition: provenance and claimed digest/size fixed at registration, `state` registered|uploading|verifying|stored|failed, `evidence_object_id` once stored) and `EvidenceObject` (digest unique, `originals/sha256/<digest>`, insert-only). Triggers refuse deleting Items, changing provenance columns, and updating or deleting Objects. Items are not `Record`s: no versions, no `audit_log`; `registered_by` is the accountability. Two Items with the same bytes share one Object.
- **Object store**: everything S3 goes through the `ObjectStore` interface (`S3ObjectStore::fromConfig()` over the `s3` disk, presigning with `evidence.public_endpoint`); tests bind `Tests\Support\FakeObjectStore::install()` and never reach S3. `Keys` owns the layout (`staging/<item id>`, `originals/sha256/<digest>`, `derived/`). Constructing the controller resolves the store, so a test that hits an evidence route without the fake needs AWS settings. `S3ObjectStoreTest` runs the real flow only when `EVIDENCE_TEST_S3_ENDPOINT` (plus `_KEY`, `_SECRET`) names a scratch S3; the gate skips it.
- **Flow**: `POST /api/v1/incidents/{incident}/evidence` (`evidence.register`) returns the Item and presigned part URLs; `GET .../{evidence}/upload` returns fresh URLs for the parts the store lacks (resume); `POST .../complete` lists the parts, closes the upload and queues `VerifyEvidence`, and calling it again re-queues a stalled verification; `POST .../by-uri` registers `s3://bucket/key` from a bucket in `EVIDENCE_IMPORT_BUCKETS` (empty by default; the app's own `staging/`, `originals/`, `derived/` are always refused); `GET` list and show need `evidence.read`. Evidence belongs to the Incident it was registered on.
- **Job**: `VerifyEvidence` runs on the `evidence` queue and connection (own Horizon supervisor, 4 hour timeout, `retry_after` above it). `Verification::run` is the logic and converges on repeat: it copies a URI source into staging, hashes the staged bytes, fails the Item on a digest or size mismatch (keeping staging and both digests), else copies to `originals/` under a per-digest advisory lock only if the key is absent (a present key of another size throws, never overwrites), links the Item and deletes staging. Run it from a test with `Evidence::verify($item)`.
- **CLI** `evidence list|show|upload|register-uri`: upload resumes from a state file and an Idempotency-Key derived from incident, digest, path and source. Pages `/incidents/{incident}/evidence` and `.../{evidence}`.

## Revisions and Entities (ADR 0041, 0046, 0047)

- **Revision seam** (`App\Revisions`, reuse it for every revisable type; never build another): a type is a head table plus a `<type>_revisions` table made by `RevisionTables::create($head, $revisions)` in its migration (needs `revision_rows_append_only()` from `2026_12_10_132000`; the helper adds the append-only triggers, `(record_id, recorded_at)` index and a composite FK so a head can only point at its own Revisions). Model: a head `final class X extends RevisedRecord` (`revisionClass()`, `referenceType()` with a `ReferenceType` case) and a `final class XRevision extends Revision` (`$table`, `payloadClass()`), plus a payload `final readonly class XPayload implements RevisionPayload` (`fromArray`/`toArray`; the whole typed content, stored as jsonb in `payload`).
- **Writes** go only through `Revisions::create($headClass, $payload, $context)` and `Revisions::append($head, $payload, $basedOnRevisionId, $context)`: one transaction that locks the head, inserts the Revision with a server-set, monotonic `recorded_at`, points the head at it, calls `$head->revisionAppended($revision)` (derive index rows there) and writes the audit row (`App\Records\AuditTrail::append`, which `Record` uses too). `RevisionContext::forRequest($request, $reason)` gives author, the open Agent Run (`CurrentRun`) and reason. A `$basedOn` that is not the head's current Revision throws `StaleRevision`.
- **Stale 409**: add one arm per type to `StaleResponse::revision()` and a `Stale<Type>` Data class (`message`, `current: <Type>Data`, `code = 'version.stale'`, as `StaleEntity`); `DataToSchema` cannot do a union `current`. The request names `based_on` (a Revision id). Never reuse the Record `version` int for Revisions.
- **Reads**: `$head->current` (load `current.author`), `$head->revisions`, `$head->revisionAsOf($t)` and `XRevision::query()->asOf($t)` (latest `recorded_at <= $t` per record, later number wins a tie). Links from other records store a Revision id, not the head id. List pages join `current_revision`, as `Entities::listing()` does.
- **Entities** (`App\Entities`, `ENT-n`): estate-wide, not under an Incident, so routes use `#[RequiresCapabilityAnywhere(Capability::X)]` (held on at least one Incident via `Standing::canAnywhere`); `entity.read`, `entity.register` (Investigator, Agent) to register and bulk import, `entity.manage` (Investigator) to revise. `EntityPayload` = kind, name, description, `EntityIdentifier`s (namespace, normalised value, `[valid_from, valid_to)` UTC with null unbounded, source). `entity_identifiers` is the flattened current-Revision identifiers (rewritten in `Entity::revisionAppended`) with a gist exclusion constraint that forbids one (namespace, value) over overlapping windows; `Entities::clashes()` pre-checks it for the friendly 409 `entity.identifier_clash` (`IdentifierClash`, `EntityClashData` with the matches) and the constraint is the race backstop. Parse request JSON with `EntityInput` (rules, cross-field checks, `payload()`), never by hand.
- **Resolve and import**: `Entities::resolve()` (GET `/entities/resolve`) never creates; callers that follow an Entity from another record go through `Entities::canonical()`, which #133 fills with the `merged_into` hop (one hop, chains collapsed at merge time) so no query joins `entities` raw. `Entities::import()` backs `POST /entities/bulk` (at most 200 items, per-item `created|existing|clash|invalid`, HTTP 200): an item whose identifiers all match one Entity exactly is `existing`, which is what makes `imladris entity import` safe to repeat (the CLI also sends a content-derived `Idempotency-Key` per batch via `Api.post(..., idempotency_key=)`).
- API `/api/v1/entities` (list `?kind=&q=`, `resolve`, register, `bulk`, show `?as_of=`, `{entity}/revisions`, PATCH with `based_on` + `reason`); pages `/entities` and `/entities/{entity}` (identifier history from Revisions, `lib/entities.ts`); CLI `entity`; skill section "Entities". Tests: `tests/Feature/Entities`, `Tests\Support\Estate` (`person()`, `register()`, `identifier()`, `body()`, `host()`).

## Records and audit

- `App\Records\Record` is the base for versioned, audited rows (`AllowlistEntry`, `Incident`, `RoleGrant`): uuid key, `version`, `author_id`, `SoftDeletes`; create tables with `RecordColumns::add($table)`. Set `author_id` on every create; saving without one throws.
- Every create, update and tombstone writes an `audit_log` row (time, Author, entity type and id, `created|updated|deleted`, before and after raw columns) in the same transaction. `audit_log` is append-only in PostgreSQL (triggers refuse UPDATE, DELETE, TRUNCATE). Never write audit rows by hand (`App\Records\AuditTrail::append` is the one writer; `Revisions` uses it too).
- Change rows only through `$record->change($expectedVersion, $attributes, $author)`, which locks the row and throws `StaleRecord` when the version differs; `App\Http\StaleResponse` turns it into 409 `{message, current}` (`Stale*` Data). Delete only with `$record->tombstone($version, $author)`; `delete()` throws. Unique constraints over live rows are partial (`where deleted_at is null`).
- Tests: `Tests\Support\Api::as($principal)` calls the API with a real Passport bearer token (`Api::rows()` types list responses for Larastan); `Tests\Support\Web::as($principal)`, `Web::named($username)` and `Web::asNamed($username)` open browser sessions. Pest `$this->x` properties are invisible to Larastan, so share setup with plain functions.

## Live updates (ADR 0016, 0026)

- Reverb, `config/broadcasting.php` and the websocket proxy hook stay as infrastructure; `routes/channels.php` defines no channels yet (browser sessions only, `web` + `auth:web`). Broadcasts queue on `broadcasts`, which the Horizon supervisor watches.

## Auth (ADR 0014, 0025)

- Browser: Socialite providers named in `AUTH_PROVIDERS` (`config/signin.php`, first is the primary), Laravel session in Valkey. `SignInProviders::get()` maps a name to a `SignInProvider`: `OidcSignIn` (generic OIDC, `config/oidc.php`), `GithubSignIn` (own `GithubProvider` over the Http facade, `services.github.base_url`/`api_url` for GHES), else `SocialiteSignIn` (any Socialite driver with a `services.<name>` entry). Routes `/auth/{provider}/redirect|callback` (`SignInController`); unknown, disabled or unconfigured providers 404. `EnforceSessionPolicy` ends sessions at 24 hours absolute. Idle expiry is `session.lifetime` (720).
- Identities: a Principal has many `App\Auth\Identity` rows (`principal_identities`: provider, subject unique per provider, username, email, `email_verified`, `admin_claim` for the OIDC Admin group, encrypted `refresh_token`). `SignIn` matches (provider, subject), else links by verified email (`ProviderIdentity::verifiedEmail()`; only OIDC `email_verified: true`, GitHub's verified primary and Google's count), else creates; a non-primary provider's taken username becomes `provider:username`, the primary provider renames. It decides the allowlist before writing anything (`NotAllowed`, 403 `auth.refused`).
- Allowlist (`App\Auth\Allowlist`): deny by default. `Allowlist::rules()` is `AUTH_ALLOWLIST`/`AUTH_ADMINS` (read-only, `AllowlistRule::parse`) plus live `AllowlistEntry` Records (system-wide, audited, `kind` email|username, optional `provider`, lower case, `is_admin`). A plain username matches the primary provider only. Admin is a matching entry with `is_admin`, or `admin_claim` on an OIDC identity. API `/api/v1/settings/allowlist` (Admin; PATCH `{version, is_admin}`, DELETE `?version=`, 409 `StaleAllowlistEntry`), page `/settings/allowlist`, CLI `allowlist`.
- Recheck: `RecheckGroups` runs at most every 15 minutes, once per principal, for browser sessions and bearer requests alike (`RecheckBearerPrincipal`). It refreshes every identity whose provider `refreshes()` (OIDC), ignores identities of providers no longer enabled, then `SignIn::readmit()` re-reads the allowlist and Admin. A refusal (IdP refusal, no refresh token, off the allowlist) revokes the principal's Passport tokens and clears refresh tokens; an IdP outage rejects the request without revoking.
- API: put routes behind the `principal` middleware (`AuthenticatePrincipal`). A bearer token means Passport, stateless, no CSRF; otherwise session cookie plus CSRF. People are `App\Models\Principal` (uuid keys, so Passport `user_id` columns are uuid).
- CLI: Passport device grant with the fixed public client `App\Auth\CliClient::ID` (seeded by migration). `DELETE /api/v1/token` revokes the calling token and its refresh token.
- Tests: `Tests\Support\FakeIdentityProvider` fakes the IdP over `Http::fake` (`email`, `emailVerified`; puts the username on the allowlist unless `allowlisted: false`), `FakeGithub` fakes a GitHub OAuth app (adds `github:<login>`), `Socialite::fake()` covers other drivers; `BrowserSession::login($provider)` and `DeviceLogin` drive the real flows. Feature tests in `tests/Feature/Auth/SignInAllowlistTest.php` and `AllowlistApiTest.php`. Passport test keys are generated in `TestCase`; production sets `PASSPORT_PRIVATE_KEY`/`PASSPORT_PUBLIC_KEY`.

## Accounts (profile, avatars)

- **Name**: `principals.display_name` stays what the provider says (rewritten on every primary sign-in); `preferred_name` (nullable, max 100) is the user's own and sign-in never touches it. Show `Principal::effectiveName()` everywhere (`PrincipalData.display_name`); `AccountData.provider_name` is the raw one.
- **Avatar**: `App\Accounts\Avatars` owns it. `AvatarImage::normalise()` is the only decoder: GD raster only (PNG, JPEG, GIF, WebP; SVG and the rest refused), EXIF orientation applied, centre-cropped, re-encoded to 256x256 WebP (no metadata). Provider pictures (`ProviderIdentity::avatarUrl`: OIDC `picture`, GitHub `avatar_url`, Socialite `getAvatar()`) are fetched server-side at sign-in (`SignIn`, after commit) and on the recheck (`RecheckGroups`, skipped when the URL is unchanged): https only, redirects https only, 4 s timeout, 2 MB; any failure is logged and the previous copy stays. Never hotlink. `principals` keeps `avatar_choice` (`AvatarChoice`: provider, upload, none), the content hashes of each copy and the source identity.
- **Storage and serving**: default disk, `avatars/{principal id}/{provider|upload}.webp`. `GET /avatars/{principal}/{sha256}` (`avatars.show`, signed-in sessions only) serves the copy whose hash matches, `private` immutable year cache; URLs carry the hash so they change with the picture. `avatar_url` is on `PrincipalData`.
- **Routes**: page `/account` (`AccountSettingsController`); API `GET|PATCH /api/v1/account` (`preferred_name`, null clears; `avatar_choice`), `POST /api/v1/account/avatar` (multipart `image`, at most 5 MB, becomes the choice), `DELETE /api/v1/account/avatar` (drops the upload). The top-bar `UserMenu` has User settings and Sign out (`POST /logout`); the cropper is `components/account/AvatarCropper.vue` over `lib/crop.ts` (own canvas code, no dependency).
- **Tests**: `tests/Feature/Account/AccountTest.php`; `Tests\Support\Images`, and `picture:` / `avatarUrl:` on `FakeIdentityProvider::install` / `FakeGithub::install`.
