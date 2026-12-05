# Decision: Live updates over Reverb, fed by the audit log; version checks on every save

Status: accepted (browser address partly superseded by 0026)
Date: 2026-12-04

## Context
imladris is not a SOC console, but several analysts work one Incident at once. Today the last write silently wins, and nobody learns that records changed under them.

## Decision
- Every mutable record carries a version. A save sends the version it read; a stale save gets 409 with the current record, and the UI shows both so the user can reapply. The API and CLI enforce the same check, so Agents cannot overwrite humans.
- Each audit-log entry, in sequence order, is broadcast through Reverb on a private channel per Incident. Channel authorisation uses the session (ADR 0014) and Incident membership.
- Broadcasts carry record type, code, action and sequence, never content, so Restricted Evidence leaks nothing. Clients fetch what they need through normal, access-checked routes.
- A client that reconnects asks for entries after its last sequence, so nothing is missed.

## Consequences
- The UI can show "N records changed" and a live review-queue count without polling.
- Reverb is another long-running process; without it the app still works, only without live updates.

## Supersedes
None
