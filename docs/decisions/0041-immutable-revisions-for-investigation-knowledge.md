# Decision: Immutable Revisions for investigation knowledge

Status: accepted
Date: 2026-12-09

## Context
The PRD (`prd-concept-draft.md` §5) requires that knowledge can be revised without losing history, that support and contradiction links point at the exact version they were made against, and that we can answer "what did we believe at time T". The existing `Record` base keeps one mutable row and writes before/after snapshots to `audit_log`; it cannot answer as-of queries, and a link to a Record follows it as it changes.

Alternatives: extend `Record` with a history table (temporal-table style), or event-source knowledge and project state. History tables still let links drift with the live row. Event sourcing needs projections and replay that the PRD does not otherwise need.

## Decision
Revisable knowledge records (Entity, Assertion, Assessment, Relationship, Vulnerability, Action and the like) are stored as **immutable Revision rows plus a head row**:

- The head row holds identity (UUIDv7, display reference such as `AST-7`) and `current_revision_id`.
- Each change inserts a new Revision row: `revision_id`, `record_id`, `number`, the full typed payload, `recorded_at` (transaction time, set by the server), `author_id`, `agent_run_id` (nullable), `reason`. Revision rows are never updated or deleted; PostgreSQL triggers refuse it, like `audit_log`.
- Links (supports, contradicts, depends-on) store the Revision id they were made against.
- As-of T means the Revision with the highest `recorded_at <= T` for each record.
- Optimistic concurrency stays: a write names the Revision it was based on and gets 409 if the head has moved.
- `audit_log` still records who did what, for accountability across all records.

Evidence tables (Evidence Object, Evidence Item, Evidence Reference) are insert-only and have no Revisions. Configuration (allowlist, Role Grants) keeps the existing `Record` pattern.

**Worked example.** An agent proposes `AST-7` "lateral movement WEB-03 → DB-02", supported by `OBS-128` (Revision r1, 2026-12-10 09:00). Reviewer Sam challenges it; the agent revises the statement to widen the time window (r2, 11:00). The support link from `OBS-128` still names r1. A report generated "as of 10:00" shows r1's wording and confidence; one generated now shows r2, and the page flags that the support was given against r1.

## Consequences
- Storage grows with every edit; Revisions are small JSONB payloads plus indexed columns, so this is acceptable at the planned scale.
- Queries for the current state join head to current Revision; as-of queries need an index on `(record_id, recorded_at)`.
- A change to source trust or timestamp interpretation marks dependent Assertions for reassessment by following links, rather than rewriting earlier Revisions.

## Supersedes
None
