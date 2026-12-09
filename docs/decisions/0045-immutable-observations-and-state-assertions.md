# Decision: Observations are immutable; estate status is State Assertions

Status: accepted
Date: 2026-12-09

## Context
Observations bridge immutable evidence and revisable knowledge (PRD §5). FR-12 needs compromise, containment, remediation and investigation coverage tracked independently, with "no evidence of compromise" kept apart from "confirmed clean". An obvious design would put editable status columns on each server and make Observations editable; both would let what dependent conclusions rest on change silently.

## Decision
- **Observations are immutable once committed.** A wrong Observation is **retracted** with a reason, and a corrected one may name the one it replaces. Assertions supported by a retracted Observation are flagged for reassessment, never changed.
- **Estate status is a State Assertion about an Entity**: an Assertion of type `entity_state` with a dimension (`compromise`, `containment`, `remediation`, `coverage`) and a value. Compromise values: `suspected`, `confirmed`, `investigated_no_evidence`, `not_compromised`. With no accepted State Assertion, the status is `unknown`. Each dimension is independent; State Assertions get Revisions, evidence, Assessments and review like any other Assertion.
- The estate overview shows, per Entity and dimension, the latest **accepted** State Assertion, and pending proposals separately.

**Worked example.** An agent's parser misreads a timestamp in `OBS-301`. An investigator retracts it ("timezone misread") and submits `OBS-355` naming it. `AST-40` ("WEB-07 compromise = suspected") cited `OBS-301`, so it shows "support retracted, reassess". Later Sam accepts `AST-52` "DB-11 coverage = investigated_no_evidence"; DB-11's compromise dimension still reads `unknown`, because there is no accepted compromise State Assertion.

## Consequences
- Status changes go through propose-and-review, so the overview may lag behind what staff believe until review.
- Counting compromised servers needs a query over current accepted State Assertions, not a column.

## Supersedes
None
