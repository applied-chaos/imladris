# Decision: Closed Incidents are read-only at the API edge, and status Events sit outside Support

Status: proposed
Date: 2026-12-04

## Context
A closed Incident must be read-only until a Lead reopens it, and every Incident Status change is recorded as an Event. Both touch rules that apply to everything else: which writes are allowed, and what Support means (every chain of Citations ends in Evidence).

## Decision
- A middleware on the Incident routes answers 423 to every write by a member while the Incident is `closed`. Routes that must keep working opt out: status changes, Timeline, Report and Import Bundle exports, Report generation and approval, and revoking an Agent token. Non-members still get 404.
- A status change is an Event of kind `incident_status`, authored by the Lead, written in the same transaction as the status. It carries no Citation. It is not a claim to be proved, so it is not Supported or Unsupported: it is excluded from the review queue and the `uncited` count, cannot be edited, deleted or cited, and cannot be the source of a Reference Link. A Finding that rests on a status change cites the Evidence behind it.
- An Incident Report footnotes a status Event to the audit log entry that recorded it.
- Status Events are not part of an Import Bundle: they are the history of the Incident they happened in.

## Consequences
- One place enforces read-only; new write routes are covered by default and a ticket must opt a route out deliberately.
- Queued jobs that write (an Import still running when the Incident closes) are not stopped by the middleware.
- Support keeps its single rule; the cost is that a status Event cannot back a Finding by itself.

## Supersedes
None
