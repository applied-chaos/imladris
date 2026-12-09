# Decision: Time is an interval with the original text, and clock-skew corrections are separate

Status: accepted
Date: 2026-12-09

## Context
Evidence comes from machines with skewed clocks, logs without timezones and records with only a date. The PRD's temporal model (§5) requires uncertainty intervals, original timestamps, recorded/discovered/import times, preserved skew corrections, and unknown times kept unknown. A single normalised UTC timestamp would be simpler, but it would throw away uncertainty and bake corrections into stored data.

## Decision
Observations and Assertions carry:
- `occurred_earliest` / `occurred_latest` (UTC; equal when exact; either may be null when unknown; never filled with import time);
- `source_timestamp`: the original text exactly as written, plus `source_timezone` and whether it was stated or assumed;
- `recorded_at` (when the source recorded it, if different), `discovered_at`, and server-set `imported_at`.

**Clock-skew corrections** are separate records on a source (an Entity or Evidence Item): offset, validity window, rationale, author. Views and the timeline apply them; stored times are never rewritten. A new or revised correction flags dependent Assertions for reassessment.

**Worked example.** WEB-03's `auth.log` says `Oct 14 03:14:07` with no year or zone. The Observation stores that text, assumed zone `Europe/London`, and the interval 2026-10-14T02:14:07Z–02:14:07Z. Later, an investigator records that WEB-03's clock ran 4 minutes fast in October. The timeline now places it at 02:10:07Z with a "skew corrected" marker; the Observation is unchanged, and `AST-7`, which relied on its ordering against DB-02, is flagged for reassessment.

## Consequences
- Every time filter and timeline query works on intervals and overlaps, not points.
- Sorting uses `occurred_earliest`, with nulls last and shown as "time unknown".

## Supersedes
None
