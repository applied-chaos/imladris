# Decision: Verdicts on Observations instead of an Indicator entity

Status: accepted (amended by 0033: Indicator records)
Date: 2026-12-03

## Context
Most incident response tools have an Indicator (IOC) table. Declaring an IP address or file malicious is one of the most consequential conclusions in an Incident (it drives blocking and attribution), yet IOC tables usually hold it as a bare label with no supporting evidence.

## Decision
There is no Indicator entity. Any Observation can carry a Verdict (`malicious`, `suspicious`, `benign` or `unknown`), which is a claim with an Author, Review State, Confidence and Citations like any other. An IOC list is produced by exporting accepted `malicious` Verdicts.

## Consequences
- Every IOC exported can be traced to the Evidence behind it.
- Adding an Indicator table later would duplicate Observations and bypass the evidence rule; do not.
- Free-form tags may exist for organising work but assert nothing.

## Supersedes
None
