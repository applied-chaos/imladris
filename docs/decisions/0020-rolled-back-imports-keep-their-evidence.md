# Decision: Rolling back an Import leaves its Evidence in place

Status: accepted
Date: 2026-12-04

## Context
An Import Bundle cannot carry Evidence; parsers and Agents upload Evidence first, then submit a bundle that cites it. Rolling back the Import removes its claims and Observations, but the Evidence was never part of the Import.

## Decision
Rollback does not touch Evidence. Evidence that nothing cites is a valid, visible state. Making Evidence part of an Import, or staging it in an open Import, was rejected for now because it changes ADR 0005 and the Import model.

## Consequences
- A rolled-back Enrichment can leave uncited lookup responses behind; they stay hashed, immutable and covered by retention and Purge.
- Revisit if uncited Evidence becomes noise in practice.

## Supersedes
None
