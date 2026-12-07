# Incident Case Record

A shared record of an IT security incident, filled in by analysts and agents, in which every conclusion can be traced back to the evidence that supports it.

## Case

**Incident**:
A single security investigation and the boundary for everything observed during it. Access is granted per Incident.
_Avoid_: Case, ticket, investigation

**Observation**:
Any record that describes what was seen during one **Incident** (a **Host**, an **IP Address**, a **User Account**, an **Event**). Observations belong to exactly one **Incident** and may be wrong.
_Avoid_: Inventory item, artefact

**Incident Status**:
The response phase an **Incident** is in: `open`, `contained`, `eradicated`, `recovered` or `closed`. Each change is recorded as an **Event** that needs no **Citation** and cannot be cited as support; a closed Incident is read-only until reopened by a **Lead**.
_Avoid_: State, stage

**Incident Report**:
A document generated from a selection of the accepted, **Supported** **Findings**, **Events**, **Indicators** and actions of an **Incident**, with every statement footnoted to its **Citations**. Selection only leaves items out; it never adds one that is not accepted and Supported.
_Avoid_: Write-up, summary

**Reference Data**:
Facts that hold regardless of any **Incident**, such as a **Vulnerability**, an **Attack Pattern**, an **Intrusion Set** or a known **Threat Actor**, shared across all Incidents.
_Avoid_: Global inventory, master data

**Attack Pattern**:
A way adversaries attempt to compromise targets, such as a MITRE ATT&CK technique, held as **Reference Data**, which **Events** and **Findings** use and **Threat Actors** use through a **Reference Link**.
_Avoid_: ATT&CK Technique, TTP, tag

**Reference Link**:
An **Incident**'s claim that a **Threat Actor** is `attributed-to` an **Intrusion Set**, or that a Threat Actor, **Event** or **Finding** `uses` an **Attack Pattern** or `targets` a **Vulnerability**. A claim with its own **Confidence**, **Citations** and **Review State**, so it needs **Support** to be accepted.
_Avoid_: Link, tag, attribution

**Retention Period**:
How long an **Incident**'s data is kept after it is closed. A **Lead** sets it when closing; an **Admin** may change it for any one **Incident** while it is closed.

**Purge**:
The **Admin**-approved removal of an **Incident**'s data once its **Retention Period** has expired, leaving only a tombstone. The only true deletion in the system.
_Avoid_: Delete, archive

**Tag**:
A label an **Author** attaches to a record of an **Incident** to group it with others, such as `key` or `needs-legal`. A record may carry many. A Tag is either system-wide or local to one Incident. It is an annotation, not a claim: it has no **Review State** and asserts nothing about what happened.
_Avoid_: Label, flag, classification (a judgement about an **Observation** is a **Verdict**)

**Category**:
The one analyst-assigned grouping of a record, chosen from a system-wide list kept for its record type (or for its **Observation** kind), such as `persistence` for an **Event** or `domain-controller` for a **Host**. Distinct from an Event's kind, which describes the source record.
_Avoid_: Type, class

**Highlight**:
A record carrying a **Tag** that has a colour, which the **Timeline** and lists show in that colour. To highlight a record, add the built-in `key` Tag.
_Avoid_: Pin, star, bookmark

## Proof

**Evidence**:
An immutable item collected during an **Incident** (a file, log extract, command output, screenshot or written observation), identified by its hash and its provenance. Never edited, only superseded.
_Avoid_: Artefact, attachment, proof

**Chain of Custody**:
The append-only history of who collected, accessed or transferred an item of **Evidence**, and when.

**Finding**:
A stated conclusion about an **Incident** that cites the **Evidence**, **Events**, **Relationships** or other Findings supporting it. A Finding with no **Citations** is allowed but is flagged as unsupported.
_Avoid_: Conclusion, hypothesis, note

**Citation**:
A pointer from a claim to an item of **Evidence**, or from a **Finding** to another claim it relies on (a **Relationship**, **Verdict**, **Reference Link**, **Event** or Finding), optionally narrowed by a locator (line range, offset, record id) and an excerpt, with a **Stance**.
_Avoid_: Reference, source, link

**Stance**:
Whether a **Citation** `supports` or `refutes` the claim it is attached to.

**Supported**:
A **Finding** is Supported when every chain of its citations ends in **Evidence**, with no cycle and no unsupported or rejected link along the way.
_Avoid_: Proven, verified

**Refuted**:
A claim is Refuted when it has at least one counted refuting **Citation** and at least as many as counted supporting ones. A refuting Citation counts when it points at **Evidence** or an accepted record; one that points at a rejected record never counts, and one that points at a proposed record waits until it is accepted. Refuted outranks Unsupported and Supported.
_Avoid_: Disproved, debunked

**Import**:
One batch of records loaded into an **Incident** by a single **Author** from a single source, reviewable and reversible as a unit.
_Avoid_: Upload, ingest, sync

**Import Bundle**:
The single versioned format in which an **Import** is submitted. Source-specific parsers produce Import Bundles; the system accepts nothing else for bulk loading.
_Avoid_: Payload, dump

**Enrichment**:
An **Import** made by an **Agent** whose **Evidence** comes from third-party lookups about existing **Observations**; each lookup response is kept as **Evidence** and every claim the Agent proposes cites it.
_Avoid_: Analyser, lookup results, threat intel

**Verdict**:
A claim that an **Observation** is `malicious`, `suspicious`, `benign` or `unknown`, with its own **Author**, **Review State** and **Citations**.
_Avoid_: IOC, tag, classification

**Indicator**:
A claim that a fixed pattern (STIX, Sigma, YARA or Snort) detects activity in this **Incident**, numbered `IN-001`, with its own **Author**, **Review State** and **Citations**, and optional links to the **Observations** it is based on and the Reference Data it indicates (ADR 0033). It is about a pattern, not about one **Observation**.
_Avoid_: IOC, signature, rule, **Verdict** (a Verdict judges one Observation; an Indicator is a separate claim)

## Roles

**Viewer**:
A member of an **Incident** who can read it but change nothing.

**Analyst**:
A member of an **Incident** who can add and change its records and accept or reject `proposed` claims.

**Lead**:
An **Analyst** who also manages membership, changes **Incident Status** and approves the **Incident Report**.

**Agent**:
A non-human **Author** acting under a token issued by a human, whose claims start `proposed` and which cannot review.
_Avoid_: Bot, automation, integration

**Admin**:
A person who manages system settings, with no automatic access to any **Incident**.

**Allowlist**:
The emails and usernames of the people allowed to sign in, set by **Admins** and the deployment. Nobody else gets in, however they authenticate.

**Relationship**:
A typed, directed link between two records (for example a **Domain Name** that `resolves-to` an **IP Address**), drawn from a fixed vocabulary of STIX relationship types plus our own, which can cite **Evidence** and carries a **Confidence**.
_Avoid_: Link, edge, association

**Confidence**:
How strongly the **Author** of a **Finding**, **Event**, **Relationship** or **Verdict** believes it holds, from 0 to 100, shown as `none`, `low`, `med` or `high`.
_Avoid_: Certainty, score, probability

**Merge**:
Recognising that two **Observations** describe the same thing: a `duplicate-of` **Relationship** with **Citations** is recorded and one record absorbs the other. Reversible.
_Avoid_: Dedupe, combine, link

**Restricted Evidence**:
**Evidence** whose content only named members of the **Incident** may see; other members see only that it exists and its hash.
_Avoid_: Confidential, private, classified

**TLP**:
A Traffic Light Protocol 2.0 marking (`CLEAR`, `GREEN`, `AMBER`, `AMBER+STRICT`, `RED`) stating with whom information may be shared outside imladris. It governs export, not access within an **Incident**; that is **Restricted Evidence**.
_Avoid_: Classification, sensitivity, confidentiality level

**PAP**:
A Permissible Actions Protocol marking (`CLEAR`, `GREEN`, `AMBER`, `RED`) stating what may be done with information, such as whether an **Observation** may be sent to a third party during **Enrichment**.
_Avoid_: Handling code, action restriction

**Export Ceiling**:
The highest **TLP** an export may contain; records marked above it are left out, and the export says how many.
_Avoid_: Clearance, sharing level, filter

**Redaction**:
Producing a new item of **Evidence** from an original with sensitive content removed. The original is never altered.
_Avoid_: Masking, sanitising

**Review State**:
Whether a claim made by an **Author** has been checked: `proposed`, `accepted` or `rejected`. Claims made by an agent start `proposed`; claims made by a human start `accepted`. Every record an agent creates is a claim, **Observations** and **Clock Skews** included. A person can accept an Observation or Clock Skew without a **Citation**; the other claims need to be Supported.

**Author**:
The authenticated human or agent that created or changed a record. Every record has one.
_Avoid_: User, owner

## Assets

**Host**:
A machine seen in an **Incident**: physical, virtual, container or cloud instance.
_Avoid_: Asset, device, server, endpoint

**IP Address**:
An IPv4 or IPv6 address seen in an **Incident**. It is tied to a **Host** only through a time-bound **Relationship**, never as a property of the Host.

**Domain Name**:
A DNS name seen in an **Incident**, tied to an **IP Address** through a time-bound `resolves-to` **Relationship**.
_Avoid_: Hostname, FQDN (as the term)

**Network**:
An address range (CIDR) seen in an **Incident**, which **IP Addresses** can be members of.
_Avoid_: Subnet, VLAN

**Service**:
Something listening on a **Host**, identified by protocol and port, optionally with product and version. A port is part of a Service, not a record of its own.
_Avoid_: Port, listener

**File**:
A file seen on a **Host** or in a source, identified by its hashes, path and Host. Distinct from **Evidence**: a collected copy of a File is Evidence linked to it.
_Avoid_: Artefact, sample, binary

## Time

**Event**:
Something that happened at a point or span of time during an **Incident**, with its time precision and the original timestamp as recorded. Has a one-line plain-text title and an optional markdown description. Expected to cite **Evidence**; flagged when it does not.
_Avoid_: Log entry, activity, action

**Actor side**:
Who acted in an **Event**: attacker, responder, other or unknown (none recorded reads as unknown). Part of the Event, independent of any **Threat Actor** it links.
_Avoid_: Side, team, attribution

**Basis**:
How an **Event** is known: measured (read from a log or system record), inferred (concluded from measured facts), assumed, owner-stated (said by the system owner, not checked) or unresolved. A measured, accepted Event is a fact on the **Timeline**.
_Avoid_: Source, provenance, certainty

**Link role**:
What a linked **Observation** is to an **Event**: its source, its target, or just involved (the default). One role per Observation per Event.
_Avoid_: Direction, endpoint

**Clock Skew**:
A correction applied to times recorded by a particular **Host**, itself backed by **Evidence**. Only an accepted Clock Skew shifts times.
_Avoid_: Drift, offset

**Timeline**:
An ordered view of **Events**, with **Clock Skew** applied, filtered by criteria such as **Review State**, **Host**, **User Account** or time range. Never edited directly.
_Avoid_: Chronology, sequence of events

## People and identities

**Threat Actor**:
An individual, group or organisation believed to act with malicious intent in an **Incident**, whether named or unidentified.
_Avoid_: Actor, attacker, adversary

**Intrusion Set**:
A named, long-running set of adversarial behaviour and resources believed to be run by one organisation, held as **Reference Data**, to which a **Threat Actor** can be `attributed-to`.
_Avoid_: APT, group, campaign

**User Account**:
An account on a system or service (such as `CORP\svc_backup` or `root`), which may be legitimate, compromised or created by a **Threat Actor**.
_Avoid_: Account (alone), user, login

**Identity**:
A real individual, group or organisation, such as an employee or the victim company, which may own **User Accounts**.
_Avoid_: Person, user, actor

## Weaknesses

**Vulnerability**:
A known weakness in a product version, usually identified by a CVE id, held as **Reference Data**.
_Avoid_: CVE (as the term), vuln

**Software**:
An **Observation** of a product at one version (name, vendor, version, CPE), not an installation of it. Identified by its CPE when given, else by vendor, name and version.
_Avoid_: Application, package

**Exposure**:
An **Observation** that a particular **Host** or **Service** is affected by a **Vulnerability** or another described weakness, with a status of `suspected`, `confirmed`, `exploited` or `remediated`.
_Avoid_: Vulnerability instance, vuln
