# Decision: Purge passes the append-only triggers through a transaction setting and a tombstone

Status: proposed
Date: 2026-12-03

## Context
ADR 0002 makes `audit_log`, Evidence and Chain of Custody append-only and allows one exception: an Admin-approved Purge of an expired closed Incident. Database triggers enforce append-only, so Purge needs a deliberate way through them. A review found the first mechanism (a session-settable setting naming the Incident) could be set by any code on the application connection with no Admin check.

## Decision
- `DELETE` on `audit_log`, `evidence` and `custody_entry` passes only when `purge_allowed(incident_id)` is true: the transaction setting `imladris.purging` equals that Incident's id and an `incident_tombstone` row for it already exists.
- Purge inserts the tombstone first, then sets the setting (`set_config(..., true)`, transaction-local) and deletes the Incident's rows. The tombstone is permanent and cannot be updated or deleted, apart from stamping `blobs_removed_at`.
- `UPDATE` and `TRUNCATE` are never allowed. Permission is per Incident, so a Purge cannot touch another Incident's rows.
- The Admin check, typed-code confirmation and Retention Period expiry are enforced in the API (`features/retention`).
- A guard test fails when a table is neither purged nor classified as holding no Incident data.

## Consequences
- Setting the GUC alone no longer deletes anything; an attacker on the connection also needs to insert a tombstone, which is itself audited and permanent.
- The application role can still forge a tombstone and then delete that Incident's history. Closing that needs a separate database role and a `SECURITY DEFINER` purge function owned by it; deferred until deployment needs it.
- Purge writes the tombstone and the deletes in one transaction, so a crash leaves either both or neither.

## Supersedes
None (implements the exception in ADR 0002)
