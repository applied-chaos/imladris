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

## Agents (ADR 0003, 0014)

- An Agent is a `Principal` of kind `agent`, named `agent:<slug>`, created on first token. `POST /api/incidents/{code}/agent-tokens` (Analyst or Lead, people only) mints a Passport personal-access token through the seeded `App\Agents\AgentClient`, bound to that Incident by an `AgentToken` record (expiry at most 90 days, shown once). Revoke with `DELETE .../agent-tokens/{id}?version=`.
- `RecordAgentUsage` (bearer stack) rejects Agent tokens without an active `AgentToken` and records each use (`use_count`, `last_used_at`, `last_used_ip`) with plain queries, so usage never versions or audits.
- New claim records take their initial Review State from `ReviewState::initialFor($author)` (Agents `proposed`, people `accepted`). Review routes call `IncidentAccess::requireReviewer`, which refuses Agents.

## Record model (ADR 0002, 0016, 0019)

Every later record type (Observation, Event, Finding and so on) reuses this; do not invent variants.

- **Model**: extend `App\Records\Record` (uuid key, `SoftDeletes`, `version`, `author_id`, optional `tlp`/`pap` overrides cast to `Tlp`/`Pap`). Implement `auditIncidentId()` (the owning Incident id, or null for system-wide rows). Create the table with `RecordColumns::add($table)` and add your own columns after it (`markings: false` for rows that are not information, `authored: false` only for rows the migration seeds).
- **Author**: set `author_id` on every create and change; saving without one throws. Never keep the current user in a singleton (Octane).
- **Audit**: `Record` writes an `audit_log` row (sequence, time, Author, entity type and id, `created|updated|deleted`, before and after snapshots of the raw columns) in the same transaction as every create, update and tombstone. Do not write audit rows by hand. `audit_log` is append-only in PostgreSQL (triggers refuse UPDATE, DELETE, TRUNCATE); the retention ticket adds the Purge exception of ADR 0010 to `audit_log_append_only()`. Sequence numbers are allocated under an advisory lock, so they rise in commit order.
- **Versions**: `version` starts at 1 and rises on every update. Change records only through `$record->change($expectedVersion, $attributes, $author)`, which locks the row and throws `App\Records\StaleRecord` when the version differs. Controllers catch it and answer 409 with a `Stale*` Data object `{message, current}` holding the stored record. PATCH bodies take a required `version`; DELETE takes `?version=`. The CLI exposes it as a required `--version`.
- **Deletes**: only `$record->tombstone($expectedVersion, $author)` (sets `deleted_at`, audited as `deleted`). `delete()` throws. Queries hide tombstones by default; re-adding creates a new row, so unique constraints must be partial (`where deleted_at is null`).
- **Markings**: Incidents hold `default_tlp`/`default_pap` (system default AMBER/AMBER in the `system_settings` row, Admin-editable at `/api/settings`). Records leave `tlp`/`pap` null to inherit. The rule that only a Lead may loosen a marking (ADR 0019) is not enforced yet; the first ticket with Analyst-editable records adds it using `Tlp::rank()` and `Pap::rank()`.
- **Access**: `IncidentAccess::require($principal, $code, Role::X)` in every Incident route. Non-members, Admins without membership and Agents not bound to it get 404; members below the role get 403. Admin is `Principal::is_admin` and only opens system settings. Agents get Analyst access only in the one Incident their active token is bound to (`App\Agents`); use `requireHuman` for routes people only and `requireReviewer` for accepting or rejecting claims.
- **API shape**: controllers return spatie Data objects or accept a `FormRequest` (Scramble reads its rules). `DataToSchema` handles scalars, enums, nullable, nested Data and `#[DataCollectionOf]` arrays; extend it for anything else. Incident codes are `INC-0001` style, allocated gap-free under a lock on the settings row.
- **Tests**: `Tests\Support\Api::as($principal)` calls the API with a real Passport bearer token; `Api::rows()` types list responses for Larastan. Pest `$this->x` properties are invisible to Larastan, so share setup with plain functions.

## Evidence (ADR 0002, 0017)

- **Model**: `App\Evidence\Evidence` extends `Record` but is immutable: PostgreSQL refuses any UPDATE or DELETE unless the row is `pending` (the retention ticket adds the Purge exception). `custody_entries` is append-only; `by` is null when the system acted. Codes are `EV-001` per Incident, gap-free under a lock on the Incident row. Only `status = registered` Evidence is citable: use `Evidence::citable()` (pending and failed never are).
- **Paths**: `GET /api/evidence/upload-policy?size_bytes=N` answers `inline` or `multipart` from `config('evidence.inline_threshold_bytes')` (default 64 MB, `EVIDENCE_INLINE_THRESHOLD_BYTES`); the Dockerfile sets PHP upload and post limits to 72M, keep them slightly above it. Inline: `POST /incidents/{code}/evidence` (multipart form), hashed by the server, registered at once. Multipart: `POST .../evidence/uploads` creates pending Evidence plus presigned part URLs, the client PUTs each part, then `POST .../{ev}/complete`; the `SettleEvidenceUpload` job re-hashes the object, then registers it (custody `collected`) or fails it (custody `verified`, not matching). Both steps are idempotent.
- **Storage**: `config('evidence.disk')` (`EVIDENCE_DISK`, S3 in AWS, MinIO in compose), one object per item at `evidence/{uuid}`. `EVIDENCE_S3_PUBLIC_ENDPOINT` is the address clients use for presigned URLs when it differs from `AWS_ENDPOINT`. Browser uploads need bucket CORS allowing PUT and exposing `ETag` (web UI tickets).
- **Reads**: `content` and `preview` append `accessed` custody; `verify` re-hashes inline up to the threshold and queues `RecheckEvidence` above it (`status: queued`). Pending and failed items answer 409.
- **Tests**: `evidenceScene()` fakes the disk; `Tests\Support\FakeMultipartUploads::install()` replaces the S3 multipart client (bytes land on the faked disk on `complete`). The CLI asks the policy endpoint first; legacy-backed CLI tests answer it through `cli_support._Inline`.
- **Real S3**: `make s3-check` (opt-in, not in `check`) runs `RealS3Test` against any S3-compatible store: `S3_TEST_ENDPOINT=http://127.0.0.1:58333 S3_TEST_KEY=imladris S3_TEST_SECRET=imladris-secret S3_TEST_BUCKET=imladris-t26 make s3-check` (path-style, bucket created if missing). Proved against SeaweedFS, including the CLI end to end (inline, multipart, Horizon-style `queue:work` settle, verify, download). Compose uses MinIO the same way.
- **Restricted Evidence (ADR 0009)**: `evidence_named_members` (`NamedMember`, a Record) holds the live named rows; an item with none is unrestricted, and the Evidence row itself is never touched. `EvidenceAccess::requireRead()` guards content, preview, verify and custody recording (agents are never named, so never read restricted content); `EvidenceViews::for()` answers `EvidenceData` (`view: full`) or the hash-only `RestrictedEvidenceData` (`view: restricted`, plus `leads`, and `named_members` for Leads only). `PUT .../{ev}/restriction {named_members}` replaces the list (Lead, non-empty, members only), `DELETE` lifts it; both append `restriction_changed` custody without names, and `Restriction` is the only writer. Members not named see only `collected`, `redaction_created` (action, time and hash flag only: `by` and `detail` blank) and `restriction_changed` (as is, no names) custody; `number` keeps its true position. `Membership::remove` calls `Restriction::dropFor` (tombstones the rows, 409 naming items when they are the only one named). The audit endpoint hides `evidence_named_members` entries from non-Leads and strips restricted `evidence` snapshots to hash fields (no `collected_by`) for non-named members. Uploads take `restricted_to[]` (uploader and collector always named) and `supersedes` needs content access.
- **Redaction**: `POST .../{ev}/redactions` (multipart, same fields as an upload, inline path only) creates new Evidence with `redacted_from`, refuses an identical hash, needs content access to the original, and appends `redaction_created` to the original.
- Not built yet: cited-by, export exclusion of Restricted Evidence (ADR 0019, export ticket); route access is Viewer to read, Analyst to write.

## Reference Data (ADR 0001, 0008, 0011)

- `App\ReferenceData`: `ReferenceItem` (kinds in `RefKind`, per-kind facts in `details`, exposed as `attributes`), `ReferenceRelation` (`uses`, `attributed-to`), `ReferenceProposal`, `ReferenceImport`. All are `Record`s without an Incident (`auditIncidentId()` is null) and without markings. Codes `REF-TA-01`, `REF-IS-01`, `REF-AP-0001`, `REF-VU-0001` are gap-free per kind under a transaction advisory lock (`ReferenceItems::lastNumber`).
- Access (`ReferenceAccess`): Admins and Leads of any Incident change items directly; Analysts of any Incident propose (a Lead or Admin accepts or rejects); everyone authenticated reads. Agents only read.
- Items change only through `ReferenceItems::change()` with the version; 409 bodies are `StaleReference` / `StaleProposal` `{message, current}`.
- STIX import: `POST /api/reference-data/imports` stores the upload on the default disk and queues `ImportReferenceBundle` (Horizon). The `ReferenceImport` row is the job reference (`queued|running|succeeded|failed`) and the sync record behind `last_sync`. `StixBundle` parses, `LoadStixBundle` writes in one transaction, matching by `stix_id` then natural key, so a rerun or a retry changes nothing. Each object keeps its source `stix_id`, relations too.

## Live updates (ADR 0016)

- `Record::audit()` dispatches `App\Incidents\AuditEntryRecorded` after commit for every audit row with an Incident. It broadcasts on private channel `incident.{code}` (event `audit.recorded`) `{record_type, code, action, sequence}` and never content. `code` is the record's `auditCode()` (Incident code; null for records without one, override it on new record types that have one).
- Broadcasts queue on `broadcasts`, which the Horizon supervisor watches. Delivery order is not guaranteed; clients order by `sequence` and catch up with `GET /api/incidents/{code}/audit?after=N` (ascending).
- Channels are authorised in `routes/channels.php` for browser sessions only (`/broadcasting/auth`, `web` + `auth:web`): Incident members, no Admins or Agents without membership.
- Tests run with `BROADCAST_CONNECTION=reverb` (fake keys, signing only) so channel auth works; fake `Illuminate\Broadcasting\BroadcastEvent` with `Queue::fake()` to assert broadcasts.

## Observations (ADR 0001, 0003, 0006)

- **Model**: `App\Observations\Observation` is a `Record` scoped to one Incident, with a `Kind` (host, ip_address, domain_name, network, service, file, user_account, identity, threat_actor, exposure), a gap-free per-Incident `code` (`HO-001`, prefix from `Kind::prefix()`, allocated by `Codes::next()` under the Incident row lock), `natural_key`, display `name`, `details` jsonb (API field `attributes`), `review_state`, and FKs `host_id` (Service, File), `target_id` (Exposure: Host or Service) and `merged_into_id` (Merge tombstone). A partial unique index keeps one live row per (Incident, kind, natural key); `Observations::ensureKeyFree()` also refuses a key held by a Merge tombstone so reversing stays possible. Listing and lookups use `Observation::query()->live()` unless a tombstone is wanted. List order is `position` (identity column), not `created_at`.
- **Kinds**: each kind is a `Kinds\KindDefinition` (rules, canonical form, `key()`, `display()`, `references()` for fields that hold another Observation's code). Add a kind by adding the enum case, a definition, and its fields to `ObservationFields`. `Drafts::make()` validates the full attribute set (refusing fields the kind lacks, resolving references in the same Incident) and returns the `Draft` written to the row, for create, edit and Merge alike. Service's product version is `product_version` because `version` is the concurrency token on PATCH.
- **Claims**: `review_state` comes from `ReviewState::initialFor($author)`. Agents may record and cite; only people merge and reverse (`requireHuman`). `tlp`/`pap` columns exist but the Observation API does not expose them yet (marking ticket).
- **Citations**: `App\Citations\Citation` (Record, polymorphic `claim_type` + `claim_id`, add a `ClaimType` case per citing record) created only through `Citations::add()`, which takes Evidence by code (or by `sha256`, code breaks ties), refuses Evidence of another Incident and anything that is not `Evidence::citable()`, and reports errors on the field passed in. Withdraw with `$citation->tombstone($version, $author)` (`DELETE ...?version=`, 409 `StaleCitation`). `ObservationPresenter::citations($type, $claimIds)` renders them; a claim type adds its own `Citations` route/Data on top.
- **Relationships** (ADR 0008): `App\Observations\Relationship`, codes `RL-001`. `RelationshipType` is the vocabulary (STIX names plus ours) with `pairs()` of (source, target) kinds, null for `related-to`; add a type there. `Relationships::record()` checks the type, kinds, two different live Observations and the window; `duplicate-of` is recorded and withdrawn by Merge only. API `GET relationship-types`, `GET|POST relationships` (`?observation=`), `GET|DELETE relationships/{RL}` (`?version=`, 409 `StaleRelationship`), citations as below. Withdrawing tombstones the Citations too.
- **Verdicts** (ADR 0006): `App\Observations\Verdict`, codes `VD-001`, `VerdictValue`. `POST observations/{obs}/verdicts` needs a supporting Citation (`ClaimType::needsSupport()`), the last supporting one cannot be withdrawn (409), `GET verdicts` filters `observation`, `verdict`, `review_state`. Response keeps `created_by_agent` (the CLI contract).
- **Reference Links**: `App\ReferenceData\ReferenceLink`, codes `LK-001` (not `RL`, which is Relationships). `uses` an Attack Pattern or `attributed-to` an Intrusion Set, from a Threat Actor Observation only; `source_type`/`source_id` are polymorphic (`LinkSource`), so Findings and Events add a case and a source rule later. One live link per (type, source, item). Per-item `incidents` count and `linked_in` on Reference Data are not built.
- **Claim Citations**: Relationships, Verdicts and Reference Links use `CitesClaims` (controller trait: `cite`, `uncite` by `?version=`) and `ClaimCitations` (`addAll` reports `citations.N.evidence`, `withdraw`, `withdrawAll`). Add a claim type by its `ClaimType` case plus a controller using the trait.
- **Merge** (`Merge\ObservationMerger`): same kind only, at least one supporting Citation, every conflicting field needs a `resolutions` choice (`survivor|absorbed|both`, `both` for plain text only). It tombstones the absorbed row, records a `duplicate-of` Relationship (absorbed to survivor) with the Citations, and runs every `Merge\MergeParticipant` (`MergeParticipants::all()`): Relationships, Services/Files on a Host, Exposures, Verdicts, Reference Links (Threat Actors; a link the survivor already has is dropped), Citations. `ObservationMerge.moved` stores each participant's snapshot, so `reverse()` restores exactly what moved (nested Merges of colliding children reverse first). A later ticket whose records hang off an Observation must add a participant there, otherwise they stay on the tombstone. Reversing is refused while a later Merge of the survivor stands, and a second time.
- **History**: `GET /incidents/{code}/observations/{obs}/history?limit&cursor` reads `audit_log` rows for the Observation and the Relationships, Citations and Merges that touch it (`Observations\History`), ids shown as codes, newest first.
- **API**: `/incidents/{code}/observations` (list `kind`, `q`; create; show incl. tombstones; PATCH with `version`; `citations`; `history`; `merge-preview?into=`; `merge`; `merges`) and `POST /incidents/{code}/merges/{id}/reverse`. Access: Viewer reads, Analyst writes, people only for merge. 409 on a stale PATCH carries `StaleObservation {message, current}`.
- **Tests**: `Tests\Support\ObservationScene::make()` (Lead, Analyst, Viewer, outsider, bound Agent in INC-0001), `->record($kind, $attrs)`, `::evidence($code, $status)` for citable Evidence without uploads, `::relate()` to draw a Relationship before its API exists; `Tests\Support\Json` gives typed reads of responses for Larastan. CLI: `observations edit --version`, `uncite --version`, `history`; contract tests in `cli/tests/test_cli_observations_api.py`.

## Findings (GLOSSARY: Finding, Citation, Supported, Refuted)

- **Model**: `App\Findings\Finding` is a `Record` with a gap-free per-Incident `code` (`FD-001`), `statement` (300), `narrative`, `confidence` 0-100 and `review_state` (`ReviewState::initialFor`). Evidence is cited through `Citations::add()` with `ClaimType::Finding`; other targets through `FindingLink` (`LinkTarget`: Relationship, Finding, Verdict, Reference Link; the Events ticket adds its case there, with its `NodeKind`). `Findings` is the service: `record()` cites inside one transaction (a bad Citation rolls the Finding and its code back), `cite()`, `uncite()`, `delete()` (tombstones the Finding and its Citations; 409 while another Finding cites it).
- **Support**: `Findings\Support\Supporter::evaluate(SupportGraph, Node)` is a pure walk (no database); `SupportGraphLoader::load()` builds the graph for an Incident (Findings, Relationships, Verdicts and Reference Links with the Observations they are about, Evidence, live Citations, `rejecters` from `audit_log`). A claim type that can be cited or judged adds a `NodeKind`, its nodes, `links` and `needs` in the loader. A proposed link is shown but not counted; a rejected one, a cycle or a missing Evidence chain breaks Support; refuting Citations count only when accepted (see Refuted in the glossary). The judged claim counts as accepted. Restricted Evidence the reader is not named on is labelled by code only (`FindingPresenter` passes `EvidenceAccess::hiddenFrom`).
- **API**: `/incidents/{code}/findings` (list `?support=all|supported|unsupported|refuted|cycle` with counts, create with optional `citations[]`, show, PATCH with `version` where `confidence: null` clears it, DELETE `?version=`), `.../{finding}/citations` (POST `target` EV-/RL-/VD-/LK-/FD- code, stance, locator, excerpt; DELETE `?version=`, 409 `StaleFindingCitation`). Viewer reads, Analyst writes (Agents too; theirs start `proposed`). 409 on a stale PATCH/DELETE carries `StaleFinding {message, current}`. Support is computed on every read, never stored.
- **Tests**: `Tests\Support\SupportScene` for pure Support cases; API tests build on `ObservationScene` and draw Relationships with `ObservationScene::relate()`. CLI: `findings edit|uncite|delete --version`; contract tests in `cli/tests/test_cli_findings_api.py`.

## Review queue (ADR 0003)

- **Kinds**: `App\Review\ReviewKind` lists what people review (Finding, Relationship, Verdict, Reference Link, Observation); a ticket adding a claim record adds its case (model, `NodeKind`, `ClaimType`, code prefix in `forCode()`), a field on `ReviewCountsData`, and a `$kind->needsSupport()` answer. `Reviews` loads live claims (merged-away Observations and tombstones are not claims) and records decisions.
- **Decisions**: `Reviews::accept()` (one code or many, all or none) and `reject()` (reason required) set `review_state` with `Record::changeAs($reviewer, ...)`: the audit row names the reviewer and `author_id` stays the claim's Author (an Agent stays the Agent). Each real change also writes a `ClaimReview` Record (reviewer, state, reason); repeating a decision changes nothing. Accepting needs the claim `Supported` (Observations excepted) and answers 409 naming the weak codes; accepting a rejected claim reverses the rejection. Rows are locked in code order inside one transaction.
- **API**: `/incidents/{code}/review` (`?kind=&agent=`; Viewer reads, Agents bound to the Incident too), `GET .../{claim}`, `POST .../{claim}/accept|reject {reason}`, `POST .../accept {codes}` (max 200). Decisions use `IncidentAccess::requireReviewer` (Analyst or Lead, people only). Not built: the `import` filter (Imports ticket adds it to the queue and counts), Events and Clock Skews (their tickets add `ReviewKind` cases).
- **Tests**: `tests/Feature/Review`; CLI contract in `cli/tests/test_cli_review_api.py`. `SupportGraph::reliantFindings()` gives `relied_on_by`.

## Timeline (GLOSSARY: Event, Clock Skew, Timeline)

- **Model** (`App\Timeline`): `Event` is a `Record` with a gap-free per-Incident `code` (`EVT-001`), `kind`, `description`, `starts_at`/`ends_at` as the source clock recorded them (UTC), `precision`, `original_timestamp`, `source_zone`, `review_state` and `link_revision` (bumped when its links change so a links-only edit still moves `version`). Evidence is cited through `Citations::add()` with `ClaimType::Event`; links to Observations (Host, User Account, Threat Actor, anything live in the Incident) are `EventLink` rows. `Events` is the service (`record()` cites and links in one transaction, `edit()`, `delete()` tombstones links and Citations and is refused with 409 while a Finding cites the Event).
- **Clock Skew**: `ClockSkew` (`CS-001`) is one live row per Host (partial unique index), seconds to add, at least one Citation (`ClaimType::ClockSkew`). `ClockSkews::replace()` tombstones the old row and writes a new one (PUT, no version); Agents' start `proposed` and an Agent may not replace an accepted one (409). Only an `accepted` Clock Skew shifts times. Skew is applied on read in `EventViews`, never stored: an Event takes the skew of its lowest-coded linked Host that has one (`other_skew_hosts` names the rest), both ends of a range shift, `recorded_time` stays raw. A Host Merge moves the absorbed Host's Event links and (when the survivor has none) its Clock Skew (`EventLinksParticipant`, `ClockSkewParticipant`).
- **Timeline**: `Timeline::build()` is computed per read (events ordered by skew-applied time then code, filtered in PHP by `TimelineFilter`), has no write routes, and carries `total`, `matched`, `uncited` and the column set (`Columns`; Time always first). `TimelineQueryRequest` accepts list parameters both as `host=a&host=b` and `host[]=a` (the CLI sends the first form). Saved filters (`SavedFilter`, names unique ignoring case, PUT and DELETE take `version`) store the filter and columns.
- **Exports** (ADR 0015, 0019): `POST /incidents/{code}/timeline/exports` creates a `TimelineExport` row (`queued`) and queues `GenerateTimelineExport` (Horizon); the job renders CSV (`CsvRenderer`, formula-defusing), JSON or PDF (`PdfRenderer`, dompdf, everything escaped) to the default disk at `timeline-exports/{id}.{format}` and records `sha256`, `size_bytes`, `event_count` on the row, which `Record` audits (the final `updated` row in `audit_log` carries the SHA-256). `GET .../exports/{id}` is the job reference, `.../download` the file with `X-Export-SHA256`. Re-running a finished export does nothing; a rerun after a crash overwrites the same object. Citations of Restricted Evidence are exported as code and hash only, never locator or excerpt. The Export Ceiling (#38) is not applied yet: filter in `Timeline::matching()` / `TimelineExports::generate()`.
- **Review**: `ReviewKind::Event` (needs Support to accept) and `ReviewKind::ClockSkew` (does not, it always carries a Citation) are in the review queue; a rejected Event breaks the Support of a Finding that cites it, and `SupportGraphLoader` has `NodeKind::Event` and `NodeKind::ClockSkew` nodes.
- **Search and graph**: `HitKind::Event` matches code and description (path `events/{code}`); each graph node lists its linked Events (`GraphEventData`, Clock Skew-applied time, rejected ones left out, proposed ones only with `review_state=include_proposed`).
- **API**: `/incidents/{code}/events` (POST, GET/PATCH/DELETE `/{EVT-001}` with `version`, `.../citations` POST and DELETE `?version=`), `/hosts/{HO-001}/clock-skew` (GET, PUT, DELETE `?version=`), `/clock-skews`, `/timeline`, `/timeline/filters`, `/timeline/exports`. Viewer reads and exports, Analyst writes (Agents too). 409 bodies: `StaleEvent`, `StaleClockSkew`, `StaleSavedFilter`, `StaleCitation`.
- **Attack Patterns**: an Event `uses` an Attack Pattern through a Reference Link (`LinkSource::Event`, source code `EVT-001` in `POST /reference-links`; Findings as a source are not built). `attack_patterns` on Event POST/PATCH (codes or ATT&CK ids, replaces the list) records or withdraws the links (`Events::syncAttackPatterns`); each link is a claim with its own Review State and Citations, shown on Events as ATT&CK ids unless rejected, withdrawn with the Event. In the Support graph an Event link `needs` its Event (so a proposed or rejected Event holds back a Finding citing the link); `ReferenceLinks::sources()` gives code and name of any link's source. Timeline has the `attack_pattern` filter (substring of the ATT&CK id) and column.
- **Not built**: Events recorded by Incident Status changes (Status ticket), STIX export of the Timeline (STIX export ticket), Export Ceiling.
- **Tests**: `Tests\Support\TimelineScene::event()/skew()` on top of `ObservationScene`; export tests fake the default disk and `Queue`, then run the job with `app()->call([new GenerateTimelineExport($id), 'handle'])`. CLI: `events edit|delete --version`, `events uncite`, `clock-skew clear --version`, `timeline export` follows the job and checks the SHA-256, `timeline filters update`; contract tests in `cli/tests/test_cli_timeline_api.py`.
