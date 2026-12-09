# Decision: Observations carry pinned OCSF 1.10.0 events inside our envelope

Status: accepted
Date: 2026-12-09

## Context
The PRD makes OCSF a P1, progressive mapping (FR-20). We chose to give Observations validated structure from day one, and to use OCSF for it rather than invent our own field sets, because the sources (EDR, cloud audit logs, SIEM exports) increasingly speak OCSF. OCSF 1.10.0 (released 2026-11-20) requires `time` on every event, which conflicts with ADR 0046: unknown times stay unknown. Assertions, custody, Actions and staff decisions stay outside OCSF (PRD §9).

## Decision
- An Observation is **our envelope plus an OCSF event**. The envelope holds what imladris owns: time per ADR 0046, Evidence References, provenance (method, tool, version, Agent Run), Entity links, Retraction, fingerprint. The event holds what the source said.
- **Pinned to OCSF 1.10.0**, and each Observation stores the version it was validated against. Moving to a later version is an explicit change; old Observations keep theirs.
- **Any OCSF 1.10.0 event class is accepted.** Deprecated classes are accepted with a warning in the response. The schema-less `other` kind holds sources nobody has mapped (summary and verbatim fields only).
- **Verbatim `source_fields`** are always kept alongside the event, so nothing is lost to a mapping.
- **`time` relaxation**: `time` may be omitted when the occurrence time is unknown. When present, it must fall within the envelope interval. The envelope is authoritative. OCSF exports fill a missing `time` from `occurred_earliest` and mark it inferred, or leave the event out.
- **`metadata.product` is the source** (OpenSSH, AWS CloudTrail, an EDR), never the extracting agent; an unknown source is `product.name = "unknown"`.
- **Validation is offline**: the JSON Schema export for every 1.10.0 class is vendored into the repo by a `make` target, checked for drift like other generated files, and validated in PHP. The schema server is never called at runtime. Errors carry the JSON pointer and the OCSF attribute name.

**Worked example.** An agent submits an sshd line from `EVD-42` as class Authentication (3002): `user.name=deploy`, `src_endpoint.ip=203.0.113.7`, `status_id=1`, `metadata.product.name=OpenSSH`, no `time` because the line lacks a year. The envelope stores the original text, an assumed zone, an interval covering the possible years, and the line reference `EVD-42:L1882`. Validation passes with the relaxation. A second agent's submission omits `class_uid` and gets `422` with `/class_uid: required (OCSF base_event.class_uid)`.

## Consequences
- The timeline and UI need a generic rendering for every class (by category, from the envelope summary), plus richer rendering for common classes.
- Our Observations are OCSF-valid except for the documented `time` relaxation; downstream OCSF tools need the export step.
- Upgrading OCSF means vendoring new schemas and choosing whether old Observations are re-validated or left on 1.10.0.

## Supersedes
None
