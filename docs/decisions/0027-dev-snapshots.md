# Decision: Development database snapshots restore through session_replication_role, in the local environment only

Status: proposed
Date: 2026-12-05

## Context
Trying an Import on a development stack is hard to undo. Import rollback (ADR 0020) tombstones what the Import created and keeps the audit trail, so the database never returns to its earlier state, and it cannot undo anything else done meanwhile. During development we want to go back to exactly the state before an Import, or before any experiment. ADR 0002 makes `audit_log`, `evidence` and `custody_entries` append-only through PostgreSQL triggers, which a plain restore would trip.

## Decision
- `App\Dev\Snapshots\DevSnapshots` copies every table in `public` into its own schema `dev_snap_<id>`, with each sequence's position, and lists them in `dev_snapshots.snapshots`. Both schemas are created on demand by the service, never by a migration, so they do not exist in production and never sit in `public` (schema discovery for Purge already filters on `public`).
- A snapshot is taken before every new Import (not for an `already_imported` replay) and on request (`dev:snapshot`, the `/dev/snapshots` page). The newest 10 unpinned snapshots are kept; pinned ones stay until deleted.
- Restore runs in one transaction under `set local session_replication_role = replica`, which disables the append-only and foreign key triggers, truncates and refills `public`, and resets sequences, so audit sequence numbers continue from the snapshot. It refuses when the `migrations` contents or the set of tables differ. Afterwards it clears the Horizon queues and the cache. Sessions and stored objects (S3) are left alone.
- Everything is gated on `APP_ENV=local`: the routes (`routes/dev.php`), the page (Admin only), the Artisan commands, and the service itself, which throws elsewhere; the Import hook does nothing elsewhere.
- The feature is called snapshot and restore, never rollback.

## Consequences
- Restore deliberately bypasses the append-only guarantee of ADR 0002 and the audit trail of everything after the snapshot is lost. That is acceptable only because it cannot run outside the local environment; the gate must stay in the service, not only in the routes.
- It needs a database user allowed to set `session_replication_role` (a superuser, as in the compose and test setups); otherwise restore fails with a clear message.
- Snapshots are full copies and grow with the data; the retention limit bounds them.
- Evidence objects uploaded after a snapshot stay in S3 as orphans, and Evidence rows restored from a snapshot may name objects that were since deleted.
- A snapshot taken inside an Import transaction disappears with it if the Import is refused.

## Supersedes
None
