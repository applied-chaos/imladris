# Glossary

imladris is where people and AI agents reconstruct security incidents from preserved evidence: what happened, when, to which assets, how sure we are, and what defenders did about it.

## Incidents and access

**Incident**:
A matter under investigation. An Incident may sit inside a parent **Incident**; a child is a sub-incident, and nesting has no fixed depth.
_Avoid_: Case, ticket

**Principal**:
Anyone who acts in imladris: a person or an **Agent**.
_Avoid_: User, account

**Agent**:
A **Principal** that is software, not a person, created by an **Administrator** and acting only through its own revocable credentials.
_Avoid_: Bot, service account

**Administrator**:
A **Principal** who runs the installation: access, sign-in rules and settings across every **Incident**.
_Avoid_: Admin user, superuser

**Role**:
What a **Principal** may do on one **Incident** and its sub-incidents: Investigator, Reviewer, Blue-team operator, Agent or Read-only stakeholder.
_Avoid_: Permission, group

**Role Grant**:
The record that gives a **Principal** a **Role** on an **Incident**.
_Avoid_: Membership, assignment

**Capability**:
One thing a **Principal** may do on an **Incident**, such as registering evidence or reviewing an **Assertion**. A **Role** is a fixed set of Capabilities; nobody is granted a Capability directly.
_Avoid_: Permission, right

**Agent Run**:
One working session of an **Agent**, recording its model, tools and purpose; everything an **Agent** submits belongs to a Run.
_Avoid_: Job, session, execution

## Evidence

**Evidence Object**:
A unique set of stored bytes, identified by its SHA-256 digest; never changed or deleted.
_Avoid_: File, blob, artefact

**Evidence Item**:
One acquisition of an **Evidence Object**: where it came from, its original path, who collected it and its custody history. Two acquisitions of identical bytes are two Evidence Items sharing one **Evidence Object**.
_Avoid_: Upload, attachment

**Evidence Reference**:
An exact place inside an **Evidence Item**, such as a byte range, a line range or a record ID.
_Avoid_: Citation, pointer, link

**Restricted**:
An **Evidence Item** whose bytes only **Principals** with the right **Role** may read; anyone on the **Incident** still sees its description. Its opposite is standard.
_Avoid_: Confidential, classified, private

**Derived Evidence**:
An **Evidence Item** made from another, such as an extracted file or a redacted copy, that keeps the link to its source.
_Avoid_: Processed copy, artefact

## Knowledge

**Observation**:
What a source recorded, cited by **Evidence References**; it says what the source contains, not that it is true.
_Avoid_: Event, log line, fact

**Track**:
A lane of the master timeline: attacker, exfiltration, defender, remediation or investigation. An **Observation** is placed on its own track if its submitter set one, else its Agent's **track default**, else its first cited source's, else the one its OCSF category implies; the choice is fixed when it is submitted.
_Avoid_: Lane, swimlane, category

**Track default**:
The track an **Agent** (set by an Administrator) or an Evidence source (set at registration) gives to the **Observations** it submits or that cite it, unless an **Observation** names its own. Changing it affects only later **Observations**.
_Avoid_: Default category, preset

**State conflict**:
Two or more Incidents hold accepted **State Assertions** that say different things about the same Entity (or Vulnerability Instance) and dimension. The latest Review still decides the value shown, but the Estate marks the cell and shows every disagreeing reading; the conflict ends when the readings agree again.
_Avoid_: Tie, mismatch, collision

**Partly corrected**:
The mark on an **Observation** whose time interval has one end inside a **Clock-skew Correction** window and the other outside it: the end inside is shifted, the other is shown as stored.
_Avoid_: Half-corrected, skew warning

**Redaction review**:
An item on an Incident's review queue, opened when a **Purge** removes Evidence or an **Observation**, asking a Reviewer to look again at each **Assertion** resting on it and each **Published Report** naming one: their statements stay readable but may quote what was removed. It stays open until a Reviewer clears it with a note.
_Avoid_: Redaction task, scrub, takedown review

**Retraction**:
The withdrawal of an **Observation** found to be wrong, with a reason; the **Observation** stays on record, and **Assertions** resting on it are flagged for reassessment.
_Avoid_: Deletion, correction, edit

**Assertion**:
A claim about what happened or what is true of an **Entity**, supported or contradicted by **Observations**; it can be revised.
_Avoid_: Finding, conclusion, verdict

**Hypothesis**:
An **Assertion** that is proposed but whose support is still unresolved.
_Avoid_: Theory, guess

**State Assertion**:
An **Assertion** that an **Entity** has a given status on one dimension: compromise, containment, remediation or coverage. With no accepted State Assertion, the status is unknown.
_Avoid_: Status, flag, label

**Estate overview**:
Every **Entity** with, per dimension, the latest accepted **State Assertion** (unknown when none) and the proposals still waiting for **Review** shown apart.
_Avoid_: Status board, dashboard

**Review**:
A Reviewer's decision on an **Assertion**: accept, dispute, refute or supersede it. Acceptance is not proof.
_Avoid_: Approval, sign-off, verification

**Assessment**:
A judgement of an **Assertion**'s confidence (unknown, low, medium, high), with rationale, author and method.
_Avoid_: Score, probability, rating

**Entity**:
A thing the investigation is about: a server, application, account, IP address, domain, process, file, dataset or actor.
_Avoid_: Asset (when meaning any entity), object, node

**Entity Identifier**:
A name or address that identifies an **Entity** during a stated period, such as a hostname, IP address or instance ID; the same value may identify different **Entities** at different times.
_Avoid_: Alias, key, label

**Merge**:
The decision that two **Entities** are one; the merged **Entity** keeps its history and points at the one it joined.
_Avoid_: Dedupe, combine

**Disposition**:
Where an **Assertion** stands: proposed, accepted, disputed, refuted, superseded or withdrawn. A **Review** sets it, except withdrawn, which the author sets.
_Avoid_: Status, state

**Stale**:
An **Assertion** whose **Review** applies to an earlier **Revision**, or whose support has since changed, so it needs reviewing again.
_Avoid_: Outdated, invalid

**Independent Support**:
How many distinct **Evidence Objects** lie behind an **Assertion**'s supporting **Observations**; repeating one source adds nothing.
_Avoid_: Corroboration count, votes

**Revision**:
One fixed version of an **Entity**, **Assertion**, **Assessment** or other revisable record. Links and as-of views point at Revisions, so what was believed at any earlier time can be shown.
_Avoid_: Version, snapshot, edit

**Clock-skew Correction**:
A recorded offset between a source's clock and real time over a period, with rationale; views apply it, stored times never change.
_Avoid_: Time fix, adjustment

## Response and weaknesses

**Action**:
Something staff or an **Agent** did or planned to do in response: planned, attempted, completed, verified, failed or cancelled. Verified needs supporting **Observations**. Attacker activity is never an Action.
_Avoid_: Task, remediation step, course of action

**Vulnerability**:
A weakness shared across **Incidents**, either a published one (CVE, CWE) or one found locally.
_Avoid_: Vuln, issue, finding

**Vulnerability Instance**:
A **Vulnerability** present on a specific **Entity**; its exposure, exploitation and remediation are **State Assertions**.
_Avoid_: Affected asset, occurrence

## Investigation and reporting

**Investigation**:
A named line of enquiry within an **Incident**, with its question, scope, **Agent Runs**, **Assertions** and **Open Questions**, so someone new can pick it up.
_Avoid_: Workstream, thread, case

**Open Question**:
Something an **Investigation** still needs to answer.
_Avoid_: TODO, gap, lead

**Briefing**:
Everything someone new needs to resume an **Investigation**, gathered in one place.
_Avoid_: Summary, handover note

**Published Report**:
A report on an **Incident** as of a stated time, kept unchangeable once published so what stakeholders were told can be shown later.
_Avoid_: Export, snapshot
