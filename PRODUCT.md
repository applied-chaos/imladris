# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Stack

Laravel (PHP 8.5) server on PostgreSQL with an Inertia + Vue web UI (ADR 0012, ADR 0013); a separate JSON API serves the Python CLI and Agents. All assets self-hosted: no CDNs, external fonts or third-party calls.

## Users

Primary: in-house incident response analysts and their Lead, working an active Incident. Long sessions, many records open at once, keyboard-heavy, often at night or in dim incident rooms. The Lead also manages membership, Incident Status and approves the Incident Report.

Secondary: Agents (non-human Authors) that write via the API and CLI, never the UI; Viewers who read only; Admins who manage system settings with no automatic Incident access.

## Product Purpose

A self-hosted, multi-user record of an IT security Incident in which every conclusion can be traced to the Evidence that supports it. Success: at any moment an analyst can answer "why do we believe this?" by following a Finding's Citations down to hashed, immutable Evidence, and the Incident Report footnotes every statement.

## Positioning

Conclusions are claims, not labels. Findings, Relationships and Verdicts carry an Author, Review State, Confidence and Citations with a Stance; a Finding is Supported only when every citation chain ends in Evidence. Agent output starts `proposed` and needs human review. There is no Indicator table: accepted `malicious` Verdicts are exported as STIX `indicator` objects (ADR 0006, ADR 0008).

## Operating Context

- Analysts triage, record Observations (Host, IP Address, Domain Name, User Account, File, Service, Network), upload Evidence and draw Relationships while the incident is live.
- Not a SOC console: no alert queue, no automatic feeds from SIEM or EDR, no automated response. Data enters by hand, by Import Bundle or by Agent.
- Agents and the CLI load bulk data only as Import Bundles; each Import is reviewable and reversible as a unit.
- A review queue of `proposed` claims is a core daily workflow.
- The Timeline (Events with Clock Skew applied) and Incident Report feed post-incident review, legal teams, insurers and regulators.

## Capabilities and Constraints

- Vocabulary is fixed by `GLOSSARY.md`; UI copy uses its terms and avoids the listed synonyms (no "IOC", "ticket", "asset", "user" for Author).
- Evidence is immutable and only superseded; every change is audited; deletes are tombstones; Purge is the only true deletion (ADR 0002).
- Observations are scoped to one Incident; Reference Data (Vulnerability, Attack Pattern, Threat Actor, Intrusion Set) is shared (ADR 0001); vocabulary follows STIX 2.1 where an equivalent exists (ADR 0008).
- Restricted Evidence shows non-named members only that it exists and its hash.
- A closed Incident is read-only until a Lead reopens it.
- Roles: Viewer, Analyst, Lead, Agent, Admin.

## Brand Commitments

Product name: imladris (lower case). No logo or other assets yet.

## Evidence on Hand

No real incident data, customers or screenshots. Mockups use invented but plausible sample Incidents; never present them as real.

## Product Principles

1. Provenance is always one step away: every claim shows its Citations and support state.
2. Unchecked is visibly different from accepted: `proposed`, unsupported and refuted states are never hidden.
3. Nothing is silently lost: history, supersession and tombstones are viewable, not erased.
4. Built for the long night: dense, calm, keyboard-first screens that hold up over hours of use.

## Accessibility & Inclusion

- WCAG 2.2 AA is a hard requirement.
- Dark theme is required for low-light use; light theme for daytime and print.
- Review State, Stance, Verdict and support state never rely on colour alone.
- The Incident Report preview must print and export to PDF cleanly.
