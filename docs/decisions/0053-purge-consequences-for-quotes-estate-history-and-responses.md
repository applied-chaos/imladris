# Decision: What a Purge does about quotes, the estate, audit history and stored responses

Status: accepted
Date: 2026-12-09

## Context
ADR 0048 lets an Administrator Purge Evidence, Observations or an Incident, and leaves four things open that a review of the first implementation found:
- Assertion statements and Published Reports may quote what was purged, and nothing asks anyone to look.
- Estate-wide Entities, Vulnerabilities and Instances (names, identifiers) mined from a purged Incident survive untouched.
- After an Incident Purge the audit entries of the rows it deleted could no longer be found through the Incident's audit export.
- Stored idempotency responses are matched to purged records by text, so bulk results and lists that name nothing in particular survive.

## Decision
- **Quotes stay readable; a Reviewer is asked.** An Assertion statement may quote Restricted or purged content, and stays readable. When an Evidence Item or an Observation is purged, every Assertion of the Incident that rests on the affected Observations (directly or through other Assertions), and every Published Report that names one of them, gets a **redaction review**: a visible item on the Incident's review queue (`GET /incidents/{incident}/redaction-reviews`) that stays open until a Reviewer clears it with a note saying what they decided. Reviews are audited Records, opened once per Purge and subject, and cleared once. An Agent cannot clear one, even holding a Reviewer grant. An Incident Purge needs none: everything it touches is deleted.
- **The estate keeps its Entities.** A Purge never deletes an Entity or a Vulnerability. It removes what only the purged content gave them: the Entity links of purged Observations (as before), Vulnerability Instances that no Incident holds any more, and the newest Revisions of an Entity or Vulnerability that an Agent Run of the purged Incident recorded, with the head returning to the Revision before them and the Entity's identifiers re-read from it. A Revision a person or another Incident recorded after those, or one that changed a merge, is built on or about them, so it and everything before it stays. The audit content of an Entity or Vulnerability that lost Revisions is cleared in full.
- **Audit history survives, without content.** When an Incident Purge deletes a row, the audit entries about it keep who, type, id, action and time (content is cleared as before) and stay in the Incident's audit export: the Purge records which Incident the row belonged to in an insert-only table, and the export reads it.
- **Stored responses are scoped.** An idempotent write on an Incident's route stores the Incident with its response. Any Purge in an Incident deletes every stored response scoped to that Incident, not only those that name a purged record.

## Consequences
- A Reviewer sees what to look at after a Purge, and the Incident's record shows that someone did.
- Clearing a review does not edit anything: a Reviewer who wants a statement changed revises or withdraws the Assertion, and Published Reports stay unchangeable, so a report that quotes purged content is cleared with a note, not rewritten.
- Whatever a person recorded in the estate stays, even if it came from purged content: a Purge cannot tell. Administrators who need more remove it by hand.
- Replaying an old idempotency key after a Purge runs the request again rather than returning the old response.
- Audit entries of a purged Incident remain exportable for as long as its tombstone.

## Supersedes
Part of ADR 0048: its silence on the four points above, and the first implementation's choices to leave Published Reports, estate-wide records and the deleted rows' audit entries as they were.
