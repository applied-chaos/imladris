# Decision: Marking changes, the default ceiling and what an export withholds

Status: accepted
Date: 2026-12-04

## Context
ADR 0019 lets any record's marking change and says every export takes an Export Ceiling, but not which route changes a marking, what an export without a ceiling does, or how Restricted Evidence and Evidence above the ceiling show up in a file. ADR 0002 freezes stored Evidence, which would stop its marking changing.

## Decision
- One route changes a marking: `PUT /incidents/{code}/records/{record}/markings` (Analyst, Agents included; version required). It refuses an Analyst or Agent making either marking looser than it is now (403); a Lead who is a person may loosen. Imports keep their own check at creation (`MarkingPolicy`) with the same rule.
- Stored Evidence stays frozen in every column except `tlp`, `pap`, `version`, `author_id` and `updated_at`.
- An export without a ceiling uses the Incident's default TLP, so a record marked stricter than the Incident default is out unless the ceiling is raised.
- Restricted Evidence and Evidence above the ceiling are left out of Reports and Timeline exports entirely: no footnote, no code, no hash. They are counted. A claim above the ceiling, or one about an Observation above it, is left out of footnotes the same way, with what it rests on. Event rows drop linked Observations and Clock Skews above the ceiling.
- The full Import Bundle export is unchanged (no ceiling, Lead only). It still cites Restricted Evidence by code and hash, because a re-import needs the Citation to keep a Verdict supported.

## Consequences
- A Report's Support is judged on the whole Incident, so a statement can lose footnotes to the ceiling and still appear; the counts say so.
- A ticket that adds an export (STIX) filters through `App\Exports\ExportCeiling`.

## Supersedes
None
