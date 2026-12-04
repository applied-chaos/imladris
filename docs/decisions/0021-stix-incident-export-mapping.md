# Decision: STIX 2.1 Incident export mapping

Status: accepted
Date: 2026-12-04

## Context
ADR 0008 aligns our vocabulary to STIX where meanings match and keeps the rest as ours. An Incident export must carry our concepts to tools such as MISP and OpenCTI without renaming them, and without leaking what sharing rules forbid.

## Decision
- **Observations** use standard STIX observable types and STIX's deterministic UUIDv5 IDs, so other tools deduplicate them. Networks are `ipv4-addr`/`ipv6-addr` holding a CIDR.
- **Finding** exports as a STIX `note` (statement in `abstract`, narrative in `content`, cited objects in `object_refs`) with an extension for Support state and Citations. `note` is a carrier only: a Finding is a claim, a note is an annotation, so Finding keeps its name everywhere else.
- **Host** is a custom `x-imladris-host` observable with its Services embedded. STIX `infrastructure` was rejected because its meaning differs.
- **Exposure** is an `exposed-to` relationship from Host to `vulnerability`, with its status in an extension.
- **Evidence** is a custom `x-imladris-evidence` object: hash, name, media type, size, collection time and custody summary, never content.
- **Verdicts**: only `malicious` becomes an `indicator` (ADR 0006). All exported Verdicts appear in an `x-imladris-verdict` extension on their observable.
- **Only accepted, Supported** Findings and Verdicts are exported; `proposed` and `rejected` claims never are.
- **Citations** export as an extension on each claim. A Citation to Evidence above the Export Ceiling or to Restricted Evidence is withheld and counted; excerpts appear only when the cited Evidence is within the ceiling.
- **Authors**: everything is `created_by_ref` the organisation's identity unless a Lead chooses to name individuals. Agents appear as `system` identities.
- **Reference Data** keeps its source `stix_id` (for example MITRE's); an ID is minted only when none is stored.
- **Determinism**: every ID is deterministic and `created`/`modified` come from record history, not export time, so re-exporting unchanged data yields the same objects. The Timeline export uses the same mapper.
- An approved Incident Report is included as a STIX `report` referencing everything exported.
- Export only: no TAXII server, no MISP-native format. A CLI command may push a bundle to an external TAXII server.

## Consequences
- Bundles from imladris merge cleanly in consuming tools and update only what changed.
- Consumers that ignore custom objects lose Hosts and Evidence detail but keep standard observables, indicators and notes.

## Supersedes
None
