# Decision: Administrators may Purge evidence and Observations, leaving tombstones

Status: accepted
Date: 2026-12-09

## Context
Everything investigative is otherwise immutable (ADR 0041, 0042, 0045). Real installations still need to remove things: a wrongly uploaded disk image full of personal data, or evidence a legal instruction says must go. Hard-deleting rows would break the reasoning trail, because Assertions would silently lose support, and it would collide with the append-only `audit_log` and Revisions.

## Decision
- An **Administrator** may **Purge** an Evidence Item, an Observation, or a whole Incident (with everything only it holds), giving a mandatory reason and typing the display reference to confirm. One Administrator is enough; there is no second approver.
- A Purge removes content: the payload, source fields and, for evidence, the bytes under originals and derived when no other Evidence Item shares the Evidence Object. A **tombstone** stays: id, display reference, digest, who purged it, when, and why.
- Dependent Assertions keep every Revision but show "support purged" and are flagged for reassessment (like a Retraction). Assertion Revisions, Reviews and Assessments cannot be purged.
- `audit_log` records the Purge. Earlier audit rows for the purged record have their before/after content cleared; their actor, time and action stay. This is the only change ever made to `audit_log`; it runs as a dedicated, audited database function and is the one exception to the trigger.
- Purge runs as a Horizon job and is idempotent: rerunning it finishes a partial purge.

**Worked example.** `EVD-90` (a laptop image) turns out to belong to an uninvolved employee. Priya, an Administrator, purges it with reason "out of scope, personal data, legal ref 2026-114". Its bytes and its 340 Observations' content are removed; `EVD-90` and `OBS-900`…`OBS-1239` remain as tombstones. `AST-61`, which cited two of those Observations, shows "support purged, reassess".

## Consequences
- One Administrator can destroy evidence alone; the audit trail and tombstones make it visible, not preventable.
- With S3 versioning on, Purge must delete every object version, not just add a delete marker.
- Turning on S3 Object Lock later will block byte removal within the retention period; Purge must then refuse or wait.

## Supersedes
None
