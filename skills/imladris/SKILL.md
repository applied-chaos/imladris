---
name: imladris
description: Sign in to Imladris, manage its sign-in allowlist, Agents and their tokens, and work with Incidents, Roles and Agent Runs through the `imladris` CLI. Use when logging the CLI in or out, checking who you are signed in as, managing the allowlist, creating Agents or issuing their tokens, opening and closing Agent Runs, listing, creating or granting access to Incidents, or finding, registering, revising or bulk-importing Entities (servers, applications, accounts) and their identifiers.
---

# Imladris

Imladris is being redesigned (OCSF-native); today the CLI covers sign-in, the allowlist, Agents and Agent Runs, Incidents with their Role Grants, and the Entity registry. For flags and arguments, `imladris <group> <command> --help` is the source of truth.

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

## Agents and Runs

- An Agent is a Principal an Administrator creates; it never signs in through a browser. It reads and writes with a token: set `IMLADRIS_URL` and `IMLADRIS_TOKEN`. `auth whoami` then says `Agent`. It sees only Incidents where it holds a Role (normally `agent`), and an Agent never holds `reviewer`: its proposals wait for a person.
- Administrators: `agent create USERNAME --name NAME`, `agent list`, `agent token AGENT_ID NAME --scope read|write` (prints the secret once; store it at once), `agent tokens AGENT_ID`, `agent revoke AGENT_ID TOKEN_ID`. A `read` token may only read; `write` may read and write.
- A Run is one session of an Agent working: model, tools and purpose. Open one before writing: `run open --model M --purpose P [--tool T ...] [--incident INC-1]` (`--incident` needs the `agent` Role there). Then `export IMLADRIS_RUN=<id>` (or put `--run ID` before the group) and every request names it.
- Every write carries an `Idempotency-Key` automatically, so a retried write by the same call is safe. Reads need neither a Run nor a key.
- Close the Run when done: `run close` (uses `IMLADRIS_RUN`). A Run no request has named for 24 hours closes itself; then open a new one. `run list` and `run show ID` read your Runs (Administrators see all).
- Refusals by code: `run.required` (no Run named), `run.unknown` (not yours or not found), `run.closed` (closed or idle: open a new one), `idempotency.required`, `token.scope` (a `read` token tried to write). After fixing a missing Run, retry.

## Entities

- An Entity (`ENT-1`) is a server, application, account or other thing; it is shared by every Incident. It has identifiers (`hostname`, `fqdn`, `ip`, `mac`, `aws_instance_id`, `username`, `email`), each valid over a period: the same address can name different Entities at different times. You need `entity.read` (every Role but `read_only_stakeholder`) on some Incident to look, `entity.register` (`investigator`, `agent`) to register, `entity.manage` (`investigator`) to revise. Administrators hold none without a grant.
- **Resolve before you register.** `entity resolve NAMESPACE VALUE [--at TIME]` finds the Entity that held that identifier then (default now) and never creates one; exit 1 and `entity.not_found` means none did. Only then `entity register NAME --kind server --identifier hostname=web-03 --identifier ip=10.0.0.5,from=2026-09-30 [--reason TEXT]`. An identifier already active on another Entity in an overlapping window is refused with 409 `entity.identifier_clash` naming that Entity: use it, do not work around it. Windows are `[from, to)`, so one Entity's address may end at the instant another's begins.
- Entities are never edited in place. `entity revise ENTITY --reason TEXT [--name N] [--add-identifier SPEC] [--end-identifier ip=10.0.0.5,to=TIME]` reads the current Revision, applies your change and records a new one, based on the Revision it read. Another Revision landing first gives 409 `version.stale` with the current Entity: read again with `entity show` and retry. `entity history ENTITY` lists every Revision (who, which Agent Run, why); `entity show ENTITY --as-of TIME` shows what was recorded then.
- Identifier SPEC is `NAMESPACE=VALUE[,from=TIME][,to=TIME][,source=TEXT]`, times ISO 8601 (a time without an offset is UTC).
- `entity import FILE [--reason TEXT]` loads an estate inventory in batches of 100: a `.csv` with a `name` column, optional `kind` (default `server`) and `description`, and one column per namespace (`;` separates several values in a cell), or a `.json` list in the API's shape. It is safe to run again: an item whose identifiers already name exactly one Entity is reported as already registered, and a batch repeats under the same `Idempotency-Key`. Clashes and invalid rows are listed per item and the command exits 1; the rest are still imported.
- Agents: every `entity register` and `entity import` needs an open Run (see Agents and Runs); a refusal by code is `run.required` or `run.closed`.
