# Decision: Claims made by agents start as proposed

Status: accepted
Date: 2026-12-03

## Context
Agents will import data and draw inferences at volume, and some inferences will be wrong. Treating agent output the same as an analyst's would let an agent write the conclusion of an Incident unchecked. Blocking agents from making claims at all would waste their usefulness.

## Decision
Every Author is either a human or an agent. Findings, Relationships and other inferred claims made by an agent start with Review State `proposed`; those made by a human start `accepted`. A human moves a proposed claim to `accepted` or `rejected`. Reports and Timelines can filter to accepted claims only.

## Consequences
- A review queue is a core workflow, not an add-on.
- Agents need their own authenticated identities, distinct from the humans running them.
- Rejecting a claim flags any Finding that relied on it.

## Supersedes
None
