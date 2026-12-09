# Product Requirements Document — Agent-Native Security Incident Investigation Platform

**Version:** 0.1 | **Status:** Adopted as the product spec; annotated with the decisions that settled or changed it | **Deployment:** Self-hosted on AWS

Blockquotes marked **Decision** link the accepted ADRs ([0041](decisions/0041-immutable-revisions-for-investigation-knowledge.md) to [0049](decisions/0049-observations-as-pinned-ocsf-events.md)) that settled or changed a requirement. Where a note and the original text differ, the ADR wins. Vocabulary is in [`GLOSSARY.md`](../GLOSSARY.md). Section 13 stays open.

## 1. Executive summary

Build a bespoke, collaborative forensic investigation platform for humans and AI agents to reconstruct complex cybersecurity incidents from historical evidence and ongoing blue-team work. The system shall establish an authoritative, evidence-backed record of what happened, when, to which assets, with what confidence, and what defenders did in response.

This is not a traditional SIEM. Live telemetry collection is not a prerequisite. The primary workflow is retrospective, manual and agent-driven ingestion of existing files, logs, forensic artefacts, reports and operational records. Timelines, attack graphs and reports are projections of the underlying investigation knowledge, not independent sources of truth.

## 2. Context and problem statement

The initial investigation comprises:

- One long-running incident containing three distinct data-exfiltration sub-incidents.
- Approximately 10–20 compromised servers and 200+ other servers whose status and investigation coverage must be tracked.
- More than 30 applications with identified vulnerabilities.
- Exploitation, reverse shells, lateral movement, data access and exfiltration.
- Historical copies of machine data, logs and other evidence.
- Staff containment, remediation and ongoing agent-assisted blue-teaming.
- Fragmented agent outputs and inconsistent records, with no automated monitoring feed.

These figures are planning context, not independently verified findings. The system must distinguish reported compromise status from evidence-backed assessments.

## 3. Goals and non-goals

### Goals

1. Preserve and catalogue original evidence with verifiable integrity and provenance.
2. Enable agents and humans to submit structured, traceable observations and conclusions.
3. Reconstruct a unified chronology of attacker, defender and investigation activity.
4. Track assets, vulnerabilities, compromise assessments, containment and remediation independently.
5. Represent uncertainty, contradictions, alternative hypotheses and changes in knowledge.
6. Produce reproducible, evidence-linked incident reports and attack graphs.
7. Coordinate concurrent investigations and identify evidence and coverage gaps.

### Non-goals for MVP

- Live SIEM ingestion, endpoint agents or continuous network monitoring.
- Automated production remediation or offensive execution.
- Autonomous acceptance of AI-generated conclusions.
- Mandatory full OCSF compliance for every record. (Observations are nevertheless OCSF events from day one; see the note under FR-20 and [ADR 0049](decisions/0049-observations-as-pinned-ocsf-events.md).)
- Dedicated graph databases, search clusters or microservices without demonstrated need.
- Integrating DFIR-IRIS or Timesketch as core dependencies.

## 4. Users and permissions

| Role | Responsibilities |
|---|---|
| Administrator | Configure access, retention, schemas and system settings |
| Investigator | Register evidence, analyse observations, propose findings and manage investigations |
| Reviewer | Review, approve, dispute or supersede findings and reports |
| Blue-team operator | Record actions, containment, remediation and verification |
| Agent | Perform scoped searches, submit observations and proposed assertions, record runs and coverage |
| Read-only stakeholder | View authorised timelines, findings and reports |

Permissions must be scoped by incident and capability. Agent identities must be distinct from human identities. Investigation permissions must not confer production execution permissions.

> **Decision:** Roles are granted per Incident, apply to its sub-incidents and map to capabilities through a fixed matrix in code. Agents are their own Principal kind with scoped, revocable tokens and never hold Reviewer; MFA for people is the identity provider's job. See [ADR 0043](decisions/0043-incident-roles-and-agent-principals.md).

## 5. Canonical domain model

| Record | Purpose |
|---|---|
| Incident | Parent incident and nested sub-incidents |
| Entity | Server, application, account, IP, domain, process, file, dataset or actor |
| EntityIdentifier | Alias or identifier with namespace, source and temporal validity |
| EvidenceObject | Immutable stored bytes, digest, size and object version |
| EvidenceItem | Acquisition-specific record, source, original path and custody history |
| EvidenceReference | Exact location within evidence: byte range, line range, record ID or equivalent |
| Observation | Source-backed description of what was recorded; not necessarily true in the real world |
| Assertion | Revisable claim about an event, entity, relationship or state |
| Assessment | Confidence, rationale, author, method and review status |
| Relationship | Typed association between records; inferred relationships are assertions |
| Vulnerability | CVE/CWE or locally identified weakness |
| VulnerabilityInstance | Weakness affecting a specific application/version/asset |
| Action | Staff, agent or defensive activity, including attempted and verified outcomes |
| Investigation | Scoped line of enquiry and coverage |
| AgentRun | Agent identity, run ID, model/tool versions and input/output provenance |
| Task | Outstanding investigation, review or remediation work |
| Revision / AuditEvent | Historical changes and accountable actor |

Use stable UUIDs or ULIDs. Keep frequently queried fields relational and use JSONB for versioned, type-specific payloads. All references must be validated. Evidence links must support many-to-many relationships.

> **Decision:** Knowledge records are stored as immutable Revisions behind a head row, and links name the exact Revision they were made against ([ADR 0041](decisions/0041-immutable-revisions-for-investigation-knowledge.md)). Evidence tables are insert-only. Observations are immutable and corrected by Retraction; estate status is a State Assertion ([ADR 0045](decisions/0045-immutable-observations-and-state-assertions.md)). Entities are resolved before they are registered, merged by redirect and split by moving identifiers ([ADR 0047](decisions/0047-entity-resolution-and-merge-by-redirect.md)). Observations are our envelope plus a pinned OCSF 1.10.0 event ([ADR 0049](decisions/0049-observations-as-pinned-ocsf-events.md)). IDs are UUIDv7 with a per-type display reference such as `AST-7` ([ADR 0044](decisions/0044-one-versioned-api-and-cli-as-agent-client.md)).

### Knowledge and evidence semantics

Evidence is immutable; knowledge is revisable. Observations describe source content, while assertions interpret it. A hypothesis is a proposed assertion with unresolved support. Evidence and observations may support, contradict or contextualise assertions. A claim must not become confirmed merely because multiple agents repeat the same source.

Maintain revision-specific links and prevent circular reasoning dependencies. Changes to source trust or timestamp interpretation must flag dependent conclusions for reassessment rather than silently rewriting history.

> **Decision:** The one exception to immutability is an Administrator Purge, which removes content and leaves a tombstone ([ADR 0048](decisions/0048-administrator-purge-with-tombstones.md)).

### Temporal model

Store occurrence time or uncertainty interval, original timestamp and timezone, recorded time, discovery time and import time where available. Preserve clock-skew corrections and their rationale. Distinguish event occurrence from state validity and database transaction time. Support as-of queries for what was believed at a previous date. Unknown times must remain unknown rather than being replaced by ingestion time.

> **Decision:** Time is an interval with the original text kept; clock-skew corrections are separate records applied in views ([ADR 0046](decisions/0046-time-as-interval-with-original-text.md)). As-of means the Revision with the highest `recorded_at` at or before T ([ADR 0041](decisions/0041-immutable-revisions-for-investigation-knowledge.md)).

### Confidence and review

Confidence levels: unknown, low, medium, high. High requires strong, relevant support and consideration of material contradictions; medium indicates credible but incomplete support; low indicates weak or indirect support. Store rationale and evidence dependencies. Track assertion disposition separately (proposed, accepted, disputed, refuted, superseded, withdrawn) and review status separately. Do not generate uncalibrated numerical probabilities. Human approval is not proof of correctness.

> **Decision:** Only a Reviewer on the Incident may accept, dispute, refute or supersede an Assertion; people may review their own, Agents never ([ADR 0043](decisions/0043-incident-roles-and-agent-principals.md)).

## 6. Functional requirements

**Priority:** P0 = MVP essential; P1 = next release; P2 = later enhancement.

| ID | Priority | Requirement and acceptance criteria |
|---|---|---|
| FR-01 | P0 | Evidence registration: upload or register existing objects, calculate SHA-256, record acquisition provenance and verify stored bytes. Duplicate bytes may share storage but retain separate acquisition records. |
| FR-02 | P0 | Evidence references: open an exact cited location in an authorised original or reproducibly derived artefact; retain mapping to original evidence. |
| FR-03 | P0 | Asset registry: register all known servers, applications and identities; preserve historical aliases and audited merge/split decisions. |
| FR-04 | P0 | Incident hierarchy: create a master incident and three or more sub-incidents; link shared entities and findings without duplication. |
| FR-05 | P0 | Observations: submit single or bulk records with evidence references, source time, extraction method and provenance. Invalid records produce actionable errors. |
| FR-06 | P0 | Assertions: propose typed claims with supporting or contradicting observations, affected entities and occurrence interval; unsupported hypotheses are explicitly labelled. |
| FR-07 | P0 | Revision and review: retain previous versions, assessments and reviewer decisions; permit challenge and supersession without deleting history. |
| FR-08 | P0 | Timeline: combine attacker, defender and investigative activity; filter by incident, asset, event type, confidence, time and review state; open supporting evidence from each item. |
| FR-09 | P0 | Agent API: authenticated, scoped, versioned REST endpoints with pagination, bulk ingestion, idempotency and structured errors. |
| FR-10 | P0 | Action tracking: record actor, target, time, purpose, outcome and evidence; distinguish planned, attempted, completed and verified actions. |
| FR-11 | P0 | Vulnerability tracking: link weakness to affected assets and applications; distinguish exposure, suspected exploitation, confirmed exploitation and remediation verification. |
| FR-12 | P0 | Estate assessments: track compromise, containment, remediation and investigation coverage independently. No evidence of compromise must not imply confirmed clean. |
| FR-13 | P0 | Search: retrieve records by IDs, aliases, time, text and structured filters; enforce access control on results and evidence. |
| FR-14 | P0 | Audit: record authenticated actor, action, target, timestamp and revision; support export of material investigation history. |
| FR-15 | P0 | Reporting: export a Markdown/JSON incident summary with material conclusions, evidence IDs, confidence, limitations and an as-of timestamp. |
| FR-16 | P1 | MCP interface: expose scoped tools backed by the same services and policies as REST. |
| FR-17 | P1 | Collaboration: live notifications of committed changes and investigation progress via Reverb; reconnecting clients reconcile with persisted state. |
| FR-18 | P1 | Attack/evidence graph: show typed, time-bounded relationships, confidence and evidence; traverse upstream/downstream dependencies. |
| FR-19 | P1 | Investigation coordination: task claiming, leases, coverage records and outstanding questions. |
| FR-20 | P1 | Progressive OCSF normalisation with pinned schema versions, validation and preservation of unmapped source fields. |

> **Decision:** **FR-01, FR-02:** intake goes through presigned staging and content-addressed originals ([ADR 0042](decisions/0042-evidence-intake-through-staging.md)); Purge is the only way bytes are deleted ([ADR 0048](decisions/0048-administrator-purge-with-tombstones.md)). **FR-03:** [ADR 0047](decisions/0047-entity-resolution-and-merge-by-redirect.md). **FR-05:** Observations are pinned OCSF 1.10.0 events inside our envelope from the MVP, not a P1 mapping; verbatim `source_fields` are always kept ([ADR 0049](decisions/0049-observations-as-pinned-ocsf-events.md)). **FR-06, FR-07:** Revisions ([ADR 0041](decisions/0041-immutable-revisions-for-investigation-knowledge.md)), Retraction ([ADR 0045](decisions/0045-immutable-observations-and-state-assertions.md)), review rights ([ADR 0043](decisions/0043-incident-roles-and-agent-principals.md)). **FR-09:** one versioned API at `/api/v1` for UI, CLI and Agents ([ADR 0044](decisions/0044-one-versioned-api-and-cli-as-agent-client.md)). **FR-12:** State Assertions ([ADR 0045](decisions/0045-immutable-observations-and-state-assertions.md)). **FR-14:** audit is append-only with one audited Purge exception ([ADR 0048](decisions/0048-administrator-purge-with-tombstones.md)). **FR-20:** the original P1 scope is brought forward for Observations by [ADR 0049](decisions/0049-observations-as-pinned-ocsf-events.md); offline validation, no runtime call to the OCSF schema server.

| FR-21 | P2 | Automated correlation suggestions, contradiction detection and semantic retrieval, subject to review. |

## 7. Agent integration contract

Agents are first-class authenticated clients. REST is the MVP interface; MCP is a proposed convenience layer. Neither may bypass domain validation or authorisation.

> **Decision:** One API serves every client; the Python CLI is the reference agent client and `skills/imladris` teaches Agents to use it. `Idempotency-Key` is required for Agent Principals, and bulk endpoints return per-item results ([ADR 0044](decisions/0044-one-versioned-api-and-cli-as-agent-client.md)). Agents get access only through Role Grants ([ADR 0043](decisions/0043-incident-roles-and-agent-principals.md)).


Suggested operations: `register_evidence`, `register_entity`, `resolve_entity`, `add_observation`, `bulk_import_observations`, `submit_assertion`, `link_evidence`, `challenge_assertion`, `record_assessment`, `record_action`, `record_vulnerability`, `search_evidence`, `get_timeline`, `get_entity_history`, `claim_investigation`, `record_coverage`.

Each write includes a schema version, authenticated identity, run ID where applicable, idempotency key and provenance. The server assigns canonical IDs and timestamps. Repeated requests with the same key and payload return the original result; conflicting reuse is rejected. Bulk submissions return per-item results and support safe retries. Agents cannot delete originals, silently overwrite findings or approve their own findings by default.

### Illustrative assertion payload

```json
{
  "schema_version": "1.0",
  "type": "lateral_movement",
  "subject_entity_id": "ENT-WEB-03",
  "object_entity_id": "ENT-DB-02",
  "incident_ids": ["INC-001", "EXFIL-002"],
  "occurred_at": {"earliest": "2026-10-14T03:14:00Z", "latest": "2026-10-14T03:17:00Z"},
  "statement": "Evidence suggests lateral movement between the two servers.",
  "supporting_observation_ids": ["OBS-00128", "OBS-00219"],
  "contradicting_observation_ids": [],
  "assessment": {"confidence": "medium", "rationale": "Correlated authentication and process records; attribution remains uncertain."},
  "mitre_techniques": ["T1021"],
  "agent_run_id": "RUN-00812"
}
```

Example only; identifiers and dates are fictional. This is an application contract, not an OCSF event.

## 8. User experience

- **Master timeline:** parallel tracks for attacker activity, exfiltration, defender actions, remediation and investigation; uncertain time ranges visible.
- **Evidence explorer:** original and derived artefacts, precise citations, integrity metadata and dependent claims.
- **Findings workspace:** confidence, support, contradictions, alternatives, revisions and review queue.
- **Estate overview:** all servers/applications, compromise status, exposure, remediation and coverage.
- **Incident workspace:** parent/sub-incident scope, narrative, evidence, tasks and reports.
- **Attack graph (P1):** relationships between assets, identities, vulnerabilities and activity; inferred edges visually distinct from direct observations.
- **Agent activity (P1):** run status, submissions, coverage and live updates.

All views must enforce the same permissions and clearly distinguish observed facts from inferred conclusions.

## 9. Technical architecture

### Confirmed stack

| Layer | Technology |
|---|---|
| Application | Laravel modular monolith |
| HTTP/PHP runtime | FrankenPHP |
| Background jobs | Laravel Horizon |
| Real-time | Laravel Reverb |
| Scheduler | Laravel Scheduler |
| Database | Amazon RDS for PostgreSQL |
| Queues/cache/locks | Amazon ElastiCache for Valkey |
| Object storage | Amazon S3 |
| Compute | AWS EC2 |
| Packaging | Docker; Docker Compose proposed |

EC2 runs application containers only. PostgreSQL and Valkey are AWS-managed services, not local containers. Use one application image with separate process containers for FrankenPHP, Horizon, Reverb and scheduler. Frontend: Inertia with Vue ([ADR 0013](decisions/0013-inertia-vue-and-separate-json-api.md)); PHP and PostgreSQL per [ADR 0012](decisions/0012-php-laravel-and-postgresql.md).

```mermaid
flowchart TD
    U[Human investigators] --> A[Laravel / FrankenPHP]
    G[AI agents] --> A
    subgraph EC2[EC2 Docker application containers]
      A --> H[Horizon workers]
      A --> R[Reverb]
      S[Scheduler] --> H
    end
    A --> P[(RDS PostgreSQL)]
    H --> P
    A --> V[(ElastiCache Valkey)]
    H --> V
    R --> V
    A --> O[(S3 evidence store)]
    H --> O
    R --> U
```

PostgreSQL is authoritative for investigation knowledge; S3 is authoritative for stored evidence bytes; Valkey is operational state, not the sole durable record of work. Use transactional outbox and idempotent consumers for durable processing and notifications. Publish Reverb notifications only after commit. Use PostgreSQL full-text search, JSONB, indexes and recursive CTEs initially; partition high-volume observations only when measurements justify it.

> **Decision:** Evidence bytes go to a staging prefix by presigned multipart upload, are verified by a Horizon job and copied to `originals/sha256/<digest>`; derived artefacts have their own prefix. Dev uses SeaweedFS, production uses S3 ([ADR 0042](decisions/0042-evidence-intake-through-staging.md)).

### Evidence processing

Register acquisition → upload to restricted staging → verify digest and size → preserve original → extract using isolated workers → validate observations → commit records → update projections. Record parser version, input/output digests and errors. Failed processing must be recoverable without modifying original evidence. Do not execute uploaded files; defend against archive traversal, decompression bombs and malicious content.

### Standards

OCSF for suitable technical observations; MITRE ATT&CK for attacker behaviour classification; CVE/CWE/CVSS for vulnerability metadata; W3C PROV concepts for derivation; STIX 2.1 optionally for threat intelligence exchange; JSON Schema/OpenAPI for submission contracts. Preserve standard versions. Do not force assertions, custody records or staff decisions into OCSF.

> **Decision:** OCSF is pinned to 1.10.0 and vendored for offline validation ([ADR 0049](decisions/0049-observations-as-pinned-ocsf-events.md)).

## 10. Security and non-functional requirements

- **Isolation:** deploy outside the compromised trust boundary; private RDS and ElastiCache endpoints, restricted security groups and authenticated access to the application.
- **Identity:** MFA for human access, scoped revocable agent credentials, least privilege, IAM instance role and managed secrets. No static AWS keys in images.
- **Encryption:** TLS in transit, encrypted RDS/EBS/S3 and managed keys; restrict evidence access and log sensitive access events.
- **Evidence preservation:** S3 versioning and appropriate Object Lock/retention after legal review; original and derived objects have separate permissions. Hash verification is integrity evidence, not proof of source authenticity.
- **Agent safety:** treat evidence as untrusted data, including embedded prompt injection. No arbitrary execution or production remediation through ingestion tools. Restrict external model disclosure, secrets and personal data.
- **Reliability:** durable import manifests, retries, dead-letter/failed-job handling and reconciliation. Separate queue and disposable cache workloads where appropriate; test Horizon/Reverb with selected Valkey configuration and TLS.
- **Recovery:** RDS automated backups and point-in-time recovery, protected S3 evidence, tested restore and EC2 redeployment procedures. Single EC2 is an accepted initial availability risk pending approval.
- **Audit:** append-oriented application audit, restricted administrative access, AWS-level logging and protected audit exports. Define retention and legal holds before destructive operations.
- **Performance:** paginated queries, streaming uploads, asynchronous processing, bounded worker concurrency and indexed time/entity queries. Benchmark with representative evidence before setting throughput and latency commitments.
- **Privacy:** role-based evidence access, redacted derived views, controlled exports and documented retention. Legal and regulatory notification duties remain human responsibilities.

Suggested AWS supporting services: IAM, KMS, Secrets Manager, CloudWatch, CloudTrail, Systems Manager and ECR. These are proposed, not confirmed deployment requirements.

## 11. Delivery plan

| Phase | Deliverables | Exit criteria |
|---|---|---|
| 0 | Domain contracts, threat model, infrastructure and access | Approved schema and isolated environment |
| 1 | Evidence registry, S3, assets, incidents, audit | Original evidence registered, verified and retrievable |
| 2 | Observations, assertions, assessments, revisions, REST | Existing agents can import traceable knowledge safely |
| 3 | Timeline, evidence explorer, search, actions and vulnerability tracking | One exfiltration sub-incident reconstructed end to end |
| 4 | Reporting, recovery tests, bulk import of remaining material | MVP acceptance criteria met |
| 5 | MCP, Reverb collaboration, graphs and investigation coordination | Concurrent investigations share consistent state |
| 6 | Progressive OCSF mapping and advanced reasoning | Measured improvements without loss of provenance |

No delivery dates are committed; sequencing is proposed.

## 12. MVP acceptance and success measures

- Reconstruct one of the three exfiltration sub-incidents using actual preserved evidence, with every material conclusion linked to exact evidence references or explicitly marked unsupported.
- Import the initial estate inventory and distinguish unknown, suspected, confirmed and investigated-with-no-evidence compromise states.
- Demonstrate that a second agent can resume an investigation without prior conversation history.
- Demonstrate conflicting submissions, revised confidence and historical as-of reporting without loss of original records.
- Re-import the same batch without duplicate observations; recover from interrupted processing.
- Show staff containment and remediation on the same chronology as attacker activity without conflating them.
- Verify unauthorised agents cannot access restricted evidence, delete originals or approve their own findings.
- Restore the database and redeploy application containers; verify evidence links and pending work reconciliation.

Track evidence-linked finding coverage, unresolved contradictions, asset investigation coverage, duplicate import rate, time to reconstruct an incident and reviewer backlog. Establish numerical targets after a baseline pilot; do not invent current metrics.

## 13. Risks and open decisions

| Risk / decision | Mitigation or required decision |
|---|---|
| Incomplete or tampered logs | Preserve source provenance, record gaps and reassess dependent claims |
| Agent hallucination or repeated source evidence | Structured submissions, independent corroboration and human review |
| Clock skew and ambiguous identities | Temporal identifiers, uncertainty intervals and audited resolution ([ADR 0046](decisions/0046-time-as-interval-with-original-text.md), [ADR 0047](decisions/0047-entity-resolution-and-merge-by-redirect.md)) |
| Evidence volumes unknown | Inventory and benchmark representative data before sizing |
| Single EC2 failure | Off-instance durable state, restore tests; decide availability requirements |
| Queue loss or eviction | Durable manifests/outbox, reconciliation and appropriate Valkey configuration |
| Legal retention and sensitive data | Confirm retention, Object Lock mode, access and disclosure policy. Object Lock waits for legal review and would constrain Purge ([ADR 0042](decisions/0042-evidence-intake-through-staging.md), [ADR 0048](decisions/0048-administrator-purge-with-tombstones.md)) |
| Frontend and authentication | Open: identity provider choice. Settled: Vue ([ADR 0013](decisions/0013-inertia-vue-and-separate-json-api.md)), agent tokens ([ADR 0043](decisions/0043-incident-roles-and-agent-principals.md)) |
| AWS sizing and topology | Decide region, RDS Multi-AZ, Valkey topology, RPO/RTO and network access |
| Standards and schemas | Open: claim taxonomy. Settled: OCSF 1.10.0 pinned ([ADR 0049](decisions/0049-observations-as-pinned-ocsf-events.md)), API versioning ([ADR 0044](decisions/0044-one-versioned-api-and-cli-as-agent-client.md)) |
| Existing evidence formats | Inventory formats, volumes, paths and acquisition history |

## 14. Architectural principles

Evidence is immutable. Knowledge is revisable. Every material conclusion has provenance. Confidence is justified. Relationships may be disputed. Time preserves both real-world validity and knowledge history. Agents are accountable users. Timelines, graphs and reports are projections. Standards support interoperability without constraining the entire domain. Investigation and production remediation remain separate trust boundaries.

## 15. Document status

This is a proposed PRD and high-level technical specification based on the stated incident context and confirmed Laravel/AWS stack. It is not a validated implementation or a forensic conclusion. API schemas, physical database migrations, infrastructure sizing, retention policy, frontend choices and performance targets require further design and approval.
