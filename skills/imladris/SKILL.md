---
name: imladris
description: Sign in to Imladris and manage its sign-in allowlist through the `imladris` CLI. Use when logging the CLI in or out, checking who you are signed in as, or listing, adding, promoting or removing allowlist entries.
---

# Imladris

Imladris is being redesigned (OCSF-native); today the CLI covers sign-in and the allowlist only. For flags and arguments, `imladris <group> <command> --help` is the source of truth.

## Connect

1. The CLI reads `IMLADRIS_URL` (the server) and `IMLADRIS_TOKEN`, else what `imladris login --url URL` stored. `login` shows a code that a signed-in person approves in a browser; `logout` revokes this device's tokens.
2. `imladris auth whoami` names the person and says `Admin` when they are one.
3. Put `--json` before the group (`imladris --json allowlist list`) whenever you parse output. A refusal exits 1 with the server's message on stderr.

## Allowlist (Admins only)

- Sign-in is deny by default. An entry is an email (`a@example.org`, matched only when verified), `provider:username`, or a username on the primary provider.
- `allowlist list` includes read-only entries from the server environment; those cannot be changed or removed.
- `allowlist add VALUE [--admin]`, `allowlist admin ID --on|--off --version N`, `allowlist remove ID --version N`. A change carries the version you read; a stale one is refused with the current entry, so read again and retry.
