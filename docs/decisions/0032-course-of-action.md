# Decision: A Course of Action is a claim record with its own status, and needs Support only once it says it is done

Status: accepted
Date: 2026-12-05

## Context
What responders did (isolated a Host, reset a password, blocked a domain) is the main output of IR, yet imladris holds it only as Finding narrative. STIX 2.1 has `course-of-action` with `mitigates` relationships. An action has two separate questions: is it the right thing to do and has the team agreed it (a claim, ADR 0003), and how far along is it (operational progress). "We reset the password" is also a statement of fact that should rest on Evidence of the act, while "we will reset the password" rests on nothing yet.

## Decision
- **Model**: `App\Actions\CourseOfAction`, a `Record` with a gap-free per-Incident `code` (`CA-001`), `name` (required, 200, STIX requires it), `description`, `status`, `owner_id` (a person who is a member of the Incident, nullable, never an Agent), `due` (date, nullable), `done_at`, `review_state` (`ReviewState::initialFor`), confidence and markings.
- **Status is not Review State**: `status` is `planned`, `in_progress`, `done` or `abandoned`, changed by a PATCH with `version` like any field, any status to any other. `done_at` is set when status becomes `done` (a past time may be given, actions are often recorded after the fact) and cleared when it leaves `done`. Review State says whether the claim, status included, is accepted.
- **Support depends on status**: a CoA that is `done` claims something happened, so accepting it needs it `Supported` (Evidence of the act: ticket, command output, screenshot). One that is `planned`, `in_progress` or `abandoned` is a decision, not a fact, and is accepted without Support, like an Observation. `ReviewKind::CourseOfAction` answers `needsSupport` from the record, not the kind. A person marking an action done without a Citation is allowed and shown Unsupported, like a Finding without Citations. An Agent moving a CoA to `done` sets it back to `proposed` (ADR 0003).
- **Citations**: Evidence through `Citations::add()` with `ClaimType::CourseOfAction`. A Finding may cite a CoA (`CitationTarget` and `NodeKind::CourseOfAction`), so "containment completed" can rest on the actions.
- **Targets**: `course_of_action_targets` rows (like `EventLink`), part of the CoA and reviewed with it, not separate claims. `mitigates` (reduces risk, STIX meaning) to an Exposure or a Vulnerability, Attack Pattern, Malware or Tool (ADR 0031) Reference item; `remediates` (removes or restores, STIX meaning, plus our use for assets) to an Exposure, Vulnerability, Malware or Tool, or a Host or User Account. Targets must be live in the Incident or existing Reference Data. Finishing an action never changes an Exposure's status by itself; the page offers to.
- **Merge**: a participant moves target rows from an absorbed Observation (a duplicate target on the survivor is dropped) and reverses them.
- **Closed Incident**: read-only like everything else (423). Closing is not refused while actions are open; the close dialog lists `planned` and `in_progress` ones, and they stay as they are until a Lead reopens.
- **Incident Report**: a section "Actions taken" lists `done` CoAs that are accepted and Supported, with targets and `done_at`, footnoted like Findings. "Outstanding actions" lists accepted `planned` and `in_progress` ones with owner and due date, without footnotes since they assert nothing happened. Abandoned and unsupported `done` actions are counted in `omitted`. Export Ceiling as for Findings.
- **STIX export**: `course-of-action` (`Ids::own()`), `name`, `description`, the claim extension, and a new `x-imladris-course-of-action` property extension with `status`, `due`, `done_at`, and owner only when `name_individuals`. Exported when accepted and not abandoned; `done` also needs Support. `mitigates` and `remediates` export as relationships to exported targets only (a target left out drops the relationship); `remediates` to a Host or User Account is our own type.
- **Imports**: bundle record type `course_of_action`, matched on lower-cased `name` plus the sorted target codes; `status` honoured for human Imports only, Agent ones start `proposed` whatever they say. Bundle export includes them.
- **API and CLI**: `/incidents/{code}/actions` (list `?status=&owner=`, create, show, PATCH, DELETE `?version=`, `.../citations`), 409 `StaleCourseOfAction`. Viewer reads, Analyst writes, Agents propose. CLI `actions add|list|show|edit|done|uncite|delete`.
- **UI**: an Actions page per Incident (status, owner, due, overdue shown) and an Actions panel on Host, User Account and Exposure pages. Create and edit forms go through `/impeccable distill` and `/impeccable layout` before merge: name, status and targets first; owner, due, description, confidence, markings and Citations disclosed progressively, since most records arrive by Import or Agent and forms serve occasional manual entry and correction.
- **Later, not decided here**: reminders for overdue actions; an Event created from `done_at`.

## Consequences
- Reports can say what was done with the same footnoted rigour as what was found, and plans do not need fake Evidence.
- `needsSupport` stops being a pure property of the kind; review and the support graph must ask the record for CoAs.
- Targets reviewed as part of the action mean a wrong target needs the whole CoA edited or rejected.
- Status changes after acceptance are ordinary edits; a person's edit to `done` keeps the claim accepted but Unsupported until cited, and the Report leaves it out until then.

## Supersedes
None
