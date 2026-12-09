---
name: imladris
description: Sign in to Imladris, manage its sign-in allowlist, and work with Incidents and who holds Roles on them through the `imladris` CLI. Use when logging the CLI in or out, checking who you are signed in as, managing the allowlist, or listing, creating or granting access to Incidents.
---

# Imladris

Imladris is being redesigned (OCSF-native); today the CLI covers sign-in, the allowlist and Incidents with their Role Grants. For flags and arguments, `imladris <group> <command> --help` is the source of truth.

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
