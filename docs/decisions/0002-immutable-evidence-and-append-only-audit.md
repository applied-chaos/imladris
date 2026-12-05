# Decision: Evidence is immutable and every change is audited

Status: accepted (local-development restore exception in 0027)
Date: 2026-12-03

## Context
The product's promise is that every conclusion can be traced to Evidence. Output may reach legal teams, insurers or regulators, and post-incident reviews routinely ask what was believed at a given moment and why it changed. Ordinary CRUD loses both.

## Decision
Evidence is immutable: stored content is SHA-256 hashed, carries provenance, and is only ever superseded, never edited. An append-only Chain of Custody records who collected, accessed or transferred each item. Every change to every other record goes to an append-only audit log (Author, time, before and after). Deletes are soft (tombstones).

## Consequences
- No hard delete path for case data; storage grows and a retention policy is needed separately.
- Any record's state at a past moment can be reconstructed.
- Correcting a mistake means superseding or tombstoning, which is more work than an edit but leaves a trail.
- The single exception is retention: when an Incident's retention period expires, an Admin-approved purge removes Evidence bytes and case data, leaving a tombstone (id, title, dates, purging Author, hash manifest).
- Redaction never edits Evidence; it creates a new Evidence item linked `redacted_from` the original.

## Supersedes
None
