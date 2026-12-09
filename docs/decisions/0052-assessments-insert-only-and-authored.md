# Decision: Assessments are insert-only; only the author or a Reviewer changes an Assertion

Status: accepted
Date: 2026-12-09

## Context
ADR 0041 lists Assessment among the revisable records. It was built as insert-only rows, one per judgement, tied to the Revision it judged, and the Assertion showed the latest one. Any holder of `assertion.propose` could add the latest Assessment or a new Revision to someone else's Assertion, silently replacing the confidence it displayed. The PRD restricts only withdrawal to the proposer.

## Decision
- An **Assessment is insert-only**, not revisable: it has no head row and no Revisions. A new judgement is a new Assessment on the Revision it judges. Assessments are never updated or deleted. This replaces Assessment in ADR 0041's list of Revisable records.
- An Assertion shows the **latest Assessment of each author** for its current Revision (`current_assessments`); the full history stays in `assessments`. The headline `assessment` remains the most recent of them, for lists and sorting.
- Only the **author** (the Principal who proposed it) or a **Reviewer** may add an Assessment or a Revision to an Assertion. Anyone else gets 403 `assertion.not_author`, Agents included: an Agent may not change a person's Assertion. An Agent holding a Reviewer grant does not count as a Reviewer here, as in review itself (ADR 0043). Withdrawal stays the proposer's alone.

## Consequences
- Two people may disagree in the open: both judgements show, neither overwrites the other.
- A person who wants to correct an Agent's Assertion proposes their own, or asks a Reviewer; they cannot edit the Agent's.
- Routes that need either `assertion.propose` or `assertion.review` accept both, then check authorship.

## Supersedes
Part of ADR 0041: Assessment as a revisable record.
