# Decision: Search reads through each kind's own visibility and indexes with expression indexes

Status: accepted

Superseded in part by 0051 (the `truncated` flag and the 500-candidate cap).
Date: 2026-12-11

## Context
Search (PRD FR-13, #142) spans Observations, Assertions, Actions, Evidence, Entities, Incidents and Investigations. Role Grants (ADR 0043) and Restricted Evidence rules decide what a caller may see, and a result, snippet or count for a hidden record is a leak. Full-text needs PostgreSQL indexes over content that models and audit rows must not carry.

## Decision
- Search owns no access rule. It reads every kind through that kind's existing seam (`ObservationVisibility`, `EvidenceVisibility`, `ActionVisibility`, `Standing`, `ReviewStates`, `SkewLookup`, `Entities::canonical`).
- An Observation citing Restricted Evidence the caller cannot read never matches text (excluded in the query), because a match confirms what it says. It is still found by reference or filter, shown `content_withheld`.
- Results carry titles only (no highlighted snippets) and no total; `truncated` is computed from visible candidates.
- Full-text uses GIN expression indexes with the `simple` configuration, not stored `tsvector` columns, so no `search` attribute reaches models, audit rows or Purge (ADR 0048). A test proves each query matches its index.

## Consequences
- A new searchable kind needs a reader in `Search` and an arm in `SearchKind::searchedBy`.
- No stemming: "login" does not match "logins". Words inside paths in JSON fields are not split.
- Changing an indexed expression needs a new migration and a change to `SearchVector`.
- Up to 500 candidates per kind are read per request; broader searches are told to narrow.

## Supersedes
None
