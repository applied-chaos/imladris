# Decision: TLP and PAP markings, and the Export Ceiling

Status: accepted
Date: 2026-12-04

## Context
Exports leave the system and must respect sharing rules; Enrichment sends data to third parties and must respect action rules. Restricted Evidence (ADR 0009) controls access inside an Incident, not sharing outside it.

## Decision
- Every Incident has a default TLP (2.0) and PAP, both `AMBER` unless an Admin changes the system default or a Lead sets them at creation. Any record may override either, in either direction.
- Analysts and Agents may only make a marking stricter. Only a Lead may loosen one. Every change is audited.
- Import Bundle records may carry `tlp` and `pap`; absent means the Incident default.
- Every export (STIX, Incident Report, Timeline) takes an Export Ceiling. Records above it are left out and the export says how many. The Incident Report carries a banner with the highest TLP included.
- The full Import Bundle export keeps each record's markings and has no ceiling; it is Lead-only.
- Restricted Evidence is never exported, whatever its TLP.
- TLP and PAP use the STIX 2.1 marking definitions (ADR 0008).

## Consequences
- Markings are part of the base schema of every record from the start of the rebuild.
- Loosening is a deliberate Lead decision, visible in the audit log.

## Supersedes
None
