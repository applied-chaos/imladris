---
name: imladris
description: Sign in to Imladris, manage its sign-in allowlist, Agents and their tokens, and work with Incidents, Roles, Agent Runs, Evidence and Entities through the `imladris` CLI. Use when logging the CLI in or out, checking who you are signed in as, managing the allowlist, creating Agents or issuing their tokens, opening and closing Agent Runs, listing, creating or granting access to Incidents, uploading and checking Evidence, or finding, registering, revising or bulk-importing Entities (servers, applications, accounts) and their identifiers, or exporting an Incident's audit history.
---

# Imladris

Imladris is being redesigned (OCSF-native); today the CLI covers sign-in, the allowlist, Agents and Agent Runs, Incidents with their Role Grants, Evidence, the Entity registry and Incident audit export. For flags and arguments, `imladris <group> <command> --help` is the source of truth.

## Connect

1. The CLI reads `IMLADRIS_URL` (the server) and `IMLADRIS_TOKEN`, else what `imladris login --url URL` stored. `login` shows a code that a signed-in person approves in a browser; `logout` revokes this device's tokens.
2. `imladris auth whoami` names the person and says `Admin` when they are one.
3. Put `--json` before the group (`imladris --json allowlist list`) whenever you parse output. A refusal exits 1 with the server's message on stderr.

## Allowlist (Admins only)

- Sign-in is deny by default. An entry is an email (`a@example.org`, matched only when verified), `provider:username`, or a username on the primary provider.
- `allowlist list` includes read-only entries from the server environment; those cannot be changed or removed.
- `allowlist add VALUE [--admin]`, `allowlist admin ID --on|--off --version N`, `allowlist remove ID --version N`. A change carries the version you read; a stale one is refused with the current entry, so read again and retry.

## Incidents

- An Incident (`INC-1`) may have sub-incidents to any depth. A Role Grant on an Incident applies to everything under it. Roles: `investigator`, `reviewer`, `blue_team_operator`, `agent`, `read_only_stakeholder`. You see only Incidents you hold a Role on (Administrators see all); anything else is a 403.
- `incident list`, `incident show INCIDENT` (names your roles and capabilities there), `incident grants INCIDENT` (includes roles inherited from ancestors).
- `incident create TITLE [--summary TEXT]` makes a top-level Incident (Administrators). `incident create TITLE --parent INCIDENT` makes a sub-incident (Investigators on the parent).
- `incident grant INCIDENT USERNAME ROLE` (Investigators, Administrators; the person must have signed in once). Only Administrators grant or revoke `reviewer`. `incident revoke INCIDENT GRANT_ID --version N` removes a grant held directly on that Incident; revoke an inherited one on the Incident it names. A stale version is refused with the current grant, so read again and retry.

## Audit

- `audit export INCIDENT [--no-descendants] [--out FILE]` (Administrators only; anyone else gets 403) prints an Incident's audit history as one JSON array, oldest first: the Incident, its sub-incidents (unless `--no-descendants`) and everything they own (Role Grants, Evidence Items and reads of them, Agent Runs opened there). Each entry names its Incident (`incident_reference`), the person (`author` is null for the system), the entity, the action and the raw `before` and `after`. With `--out` it writes the file instead. The first export is itself recorded as an `exported` entry.

## Agents and Runs

- An Agent is a Principal an Administrator creates; it never signs in through a browser. It reads and writes with a token: set `IMLADRIS_URL` and `IMLADRIS_TOKEN`. `auth whoami` then says `Agent`. It sees only Incidents where it holds a Role (normally `agent`), and an Agent never holds `reviewer`: its proposals wait for a person.
- Administrators: `agent create USERNAME --name NAME`, `agent list`, `agent token AGENT_ID NAME --scope read|write` (prints the secret once; store it at once), `agent tokens AGENT_ID`, `agent revoke AGENT_ID TOKEN_ID`. A `read` token may only read; `write` may read and write.
- A Run is one session of an Agent working: model, tools and purpose. Open one before writing: `run open --model M --purpose P [--tool T ...] [--incident INC-1]` (`--incident` needs the `agent` Role there). Then `export IMLADRIS_RUN=<id>` (or put `--run ID` before the group) and every request names it.
- Every write carries an `Idempotency-Key` automatically, so a retried write by the same call is safe. Reads need neither a Run nor a key.
- Close the Run when done: `run close` (uses `IMLADRIS_RUN`). A Run no request has named for 24 hours closes itself; then open a new one. `run list` and `run show ID` read your Runs (Administrators see all).
- Refusals by code: `run.required` (no Run named), `run.unknown` (not yours or not found), `run.closed` (closed or idle: open a new one), `idempotency.required`, `token.scope` (a `read` token tried to write). After fixing a missing Run, retry.

## Evidence

- An Evidence Item (`EVD-1`) is one acquisition of bytes on an Incident: source, original path, collector, acquired time and the SHA-256 and size you claim. The server proves the claim; identical bytes registered twice are two Items sharing one stored object. Registering needs `evidence.register` (Investigators); reading needs `evidence.read`. A Read-only stakeholder holds `evidence.read_derived`: Derived Evidence only (originals 404).
- Sensitivity is `standard` or `restricted`, fixed at registration. Anyone who can see an Item sees its description, but Restricted bytes need `evidence.read_restricted` (Investigators and Reviewers, never an Agent): otherwise 403 `evidence.restricted`. Every Restricted read is written to an append-only access log before any byte is returned.
- Derived Evidence (an extract, a redacted copy) is registered like any Item with `--derived-from EVD-n`; it records its source, is stored under the `derived/` prefix and is Standard unless you say `--restricted`. The source must be an Item you may read.
- `evidence upload INCIDENT FILE --source S --collector C --acquired-at ISO8601 [--original-path P] [--sha256 D] [--no-wait] [--timeout N]` hashes the file, registers it, PUTs each part straight to the object store, completes, then waits until `stored` or `failed`. `--sha256` is checked against the file, not trusted.
- Resume: if an upload is interrupted, run the same command again. The CLI keeps a small state file (beside the credentials, keyed by Incident, digest, source and path), asks the server for fresh URLs for only the missing parts, and finishes. Registration carries a deterministic `Idempotency-Key`, so a rerun never creates a second Item.
- `evidence upload` and `register-uri` also take `--restricted` and `--derived-from EVD-n`.
- `evidence read INCIDENT EVD-1 (--bytes FIRST-LAST | --lines FIRST-LAST) [-o FILE]` writes a range of the stored bytes to stdout or a file: bytes are zero-based, lines one-based, both inclusive; a range past the end is clamped, one starting past it is 416, one over the server cap (8 MiB by default) is 422 `evidence.range_too_large`. Cite places as Evidence References (`bytes:0-99`, `lines:10-20`).
- `evidence register-uri INCIDENT s3://bucket/key --source S --collector C --acquired-at ISO8601 --sha256 D --size N` registers an object already in S3. Only buckets the deployment allows (`EVIDENCE_IMPORT_BUCKETS`) are accepted, never the app's own `staging/`, `originals/` or `derived/` keys; otherwise 422.
- States: `registered`, `uploading`, `verifying`, `stored`, `failed`. On `failed` the command exits 1 and prints the claimed and the found digest and size; the staged bytes are kept for inspection. Failed is final: register again with the right claim.
- `evidence list INCIDENT`, `evidence show INCIDENT EVD-1` (integrity, provenance, Items sharing the bytes).

## Entities

- An Entity (`ENT-1`) is a server, application, account or other thing; it is shared by every Incident. It has identifiers (`hostname`, `fqdn`, `ip`, `mac`, `aws_instance_id`, `username`, `email`), each valid over a period: the same address can name different Entities at different times. You need `entity.read` (every Role but `read_only_stakeholder`) on some Incident to look, `entity.register` (`investigator`, `agent`) to register, `entity.manage` (`investigator`) to revise. Administrators hold none without a grant.
- **Resolve before you register.** `entity resolve NAMESPACE VALUE [--at TIME]` finds the Entity that held that identifier then (default now) and never creates one; exit 1 and `entity.not_found` means none did. Only then `entity register NAME --kind server --identifier hostname=web-03 --identifier ip=10.0.0.5,from=2026-09-30 [--reason TEXT]`. An identifier already active on another Entity in an overlapping window is refused with 409 `entity.identifier_clash` naming that Entity: use it, do not work around it. Windows are `[from, to)`, so one Entity's address may end at the instant another's begins.
- Entities are never edited in place. `entity revise ENTITY --reason TEXT [--name N] [--add-identifier SPEC] [--end-identifier ip=10.0.0.5,to=TIME]` reads the current Revision, applies your change and records a new one, based on the Revision it read. Another Revision landing first gives 409 `version.stale` with the current Entity: read again with `entity show` and retry. `entity history ENTITY` lists every Revision (who, which Agent Run, why); `entity show ENTITY --as-of TIME` shows what was recorded then.
- Identifier SPEC is `NAMESPACE=VALUE[,from=TIME][,to=TIME][,source=TEXT]`, times ISO 8601 (a time without an offset is UTC).
- `entity import FILE [--reason TEXT]` loads an estate inventory in batches of 100: a `.csv` with a `name` column, optional `kind` (default `server`) and `description`, and one column per namespace (`;` separates several values in a cell), or a `.json` list in the API's shape. It is safe to run again: an item whose identifiers already name exactly one Entity is reported as already registered, and a batch repeats under the same `Idempotency-Key`. Clashes and invalid rows are listed per item and the command exits 1; the rest are still imported.
- **Merge and split** need `entity.manage` (`investigator`; Agents cannot) and a `--reason`; nothing merges automatically. `entity merge B --into A --reason TEXT` records a Revision on B marking it merged into A: `entity resolve` and every view that follows an Entity then give A, and B keeps its history (`entity show B` prints `Merged into ENT-n`). Chains collapse, so a redirect is always one hop; merging B into the Entity it already points at changes nothing. Refusals: 409 `entity.merge_target_merged` (A was itself merged: merge into what it points at), `entity.already_merged` (B points elsewhere), `entity.merged` (a merged Entity cannot be revised or split), `version.stale`. A wrong merge is undone by a split, never by deleting. `entity split ENTITY --name NAME --move NAMESPACE=VALUE[,from=TIME][,to=TIME] [--move ...] [--kind K] --reason TEXT` creates a new Entity holding the identifiers you name (exact window, each must be held now) and records a Revision on the old one without them; it must keep at least one.
- Agents: every `entity register` and `entity import` needs an open Run (see Agents and Runs); a refusal by code is `run.required` or `run.closed`.

## Observations

- An Observation (`OBS-1`) is what a source recorded, cited by Evidence References. It is **our envelope around an OCSF 1.10.0 event** (or `other`, for a source nobody has mapped). It says what the source contains, not that it is true. Submitting needs `observation.submit` (`investigator`, `agent`); reading needs `observation.read`. Observations are immutable: nothing edits or deletes one.
- Item shape (`observation add INCIDENT FILE`, `observation import INCIDENT MANIFEST`):
  `{"kind": "ocsf", "event": {...OCSF event...}, "source_fields": {...verbatim...}, "summary": "optional", "occurred": {...}, "evidence": [{"item": "EVD-42", "reference": "lines:1882-1882"}], "provenance": {"method": "parser|manual|model", "tool": "name", "tool_version": "1.2"}, "entities": [{"entity": "ENT-3", "role": "target"}]}`.
  `kind: "other"` has no `event`: send a required `summary` (one line) and `source_fields` only.
- **The event** is any OCSF 1.10.0 class (`class_uid`), validated offline against the vendored schema: send the class's required attributes (`category_uid`, `type_uid` = class_uid*100+activity_id, `activity_id`, `severity_id`, `metadata.version` = `1.10.0`, `metadata.product`, and what the class names). `metadata.product` is the **source** (OpenSSH, CloudTrail, an EDR), never you; an unknown source is `product.name: "unknown"`. A deprecated class is accepted with a `warning`. Unknown attributes are not rejected, but put what OCSF does not model in `source_fields` or `unmapped`.
- `source_fields` are the source's own fields exactly as written (a non-empty object, at most 256 KiB). Keep them whatever you map.
- **Time (ADR 0046).** `time` in the event may be omitted when you do not know it; never invent one. `occurred` holds `earliest` and `latest` (ISO 8601 with a zone; null is unknown, never import time), `source_timestamp` (the original text exactly as written), `source_timezone` with `timezone_assumed` (true if you guessed the zone, false if the source stated it), `recorded_at`, `discovered_at`. If the event has a `time` and you send no interval it is taken as exact; if you send an interval, `time` must fall inside it (the envelope is authoritative).
- **Cite every Observation**: at least one `evidence` entry, `reference` is `bytes:a-b` (zero-based), `lines:a-b` (one-based) or `record:id`, both ranges inclusive. The Item must be on this Incident and visible to you.
- **Entities**: resolve first (`entity resolve`), then link by reference. An unknown Entity is refused; links follow merge redirects.
- **Errors** are `{pointer: [messages]}`: the JSON pointer into your item and, for event problems, the OCSF attribute, e.g. `/event/class_uid: required (OCSF base_event.class_uid)`, `/event/src_endpoint/ip: ... (OCSF network_endpoint.ip)`. In `import`, pointers are relative to each item.
- **Safe to repeat.** The same content (incident, class, event, source fields, time, cited places; not who, which tool or which key) is stored once: sending it again returns `duplicate` with the existing `OBS-n`. `observation import` sends batches (at most 100 items and 4 MiB) under a key derived from their content, so a rerun after any failure replays or deduplicates: re-run the same command until it reports no `invalid`. Invalid items are listed and the command exits 1; the others are still imported.
- Agents: every `observation add` and `observation import` needs an open Run (see Agents and Runs).
- `observation list INCIDENT [--evidence EVD-1] [--entity ENT-1] [--class-uid N]` (event and source fields are left out of lists), `observation show INCIDENT OBS-1`. Content that came from Restricted Evidence you may not read is withheld (`content_withheld`).
