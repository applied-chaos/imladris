# Decision: Search and the Timeline are read as streams, not capped candidate sets

Status: proposed
Date: 2026-12-09

## Context
ADR 0050 reads up to 500 candidates per kind for a search, filters and ranks them in PHP, and sets `truncated` when more exist. The Timeline did the same with 5000 records per kind. A narrow filter over a large Incident could return nothing and say only "truncated", because the filter ran after the cap. A cap that drops matches is a correctness bug, and reading everything is unbounded memory.

## Decision
- **Search.** Each kind is a lazy stream in rank order, read a chunk at a time (`search.chunk`, 100) and merged; the page takes the best results until it is full. The cursor is the result key (score, kind order, reference number) and is applied in SQL, so a later page does not re-read earlier ones. The integer score is computed in SQL (`round(ts_rank_cd * 1e6)`) and read back, so ordering, seek and keys agree. Filters that SQL can decide (type, window, confidence, review status) run there; the rest run in PHP while streaming, so a skipped row never starves a page. `truncated` is removed from the API, UI and CLI.
- **Timeline.** Each kind is read in order of its stored instant (the earliest bound, else the latest) a chunk at a time (`timeline.chunk`, 200) by keyset. A Clock-skew Correction moves an Observation by at most the Incident's largest absolute offset (maxSkew), so every effective instant lies within maxSkew of its stored instant. Items are buffered and emitted in effective order (instant, kind order, reference number) once every kind has been read past that item's effective instant plus maxSkew. Memory per request is the page plus the skew window. The cursor is (effective instant, kind order, reference number); reading starts from the cursor instant minus maxSkew. Items with no known time are listed on the first page only, at most 200 with `unknown_truncated`. `truncated` is removed.
- **`as_of`.** An Assertion or Action may have had another interval in an earlier Revision, which the stored columns do not show, so at `as_of` those two kinds are read whole and sorted. That path is bounded by the Incident's size, not by the page.

## Consequences
- No result is lost to a cap, and a page's memory no longer grows with the Incident, except for `as_of` reads of Assertions and Actions.
- Observation stored times are immutable and Assertions and Actions carry no skew, so only Observations use maxSkew. A very large Correction widens the buffered window.
- A late deep page of a text search still reads the ranks before it from the index, not their rows.
- Changes the contract of `SearchPage` and `TimelinePage` (no `truncated`).

## Supersedes
Part of ADR 0050: its lines that `truncated` is computed from visible candidates and that up to 500 candidates per kind are read per request.
