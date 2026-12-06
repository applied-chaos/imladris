# Decision: Tags and Categories are audited annotations, not claims

Status: accepted
Date: 2026-12-06

## Context
Analysts need to group, highlight and select records across an Incident: to mark the Events that matter, gather what goes to legal, and pick report content. Every other record an Agent creates is a claim (ADR 0003), with a Review State and, for most types, a need for Support. Treating grouping labels the same way would put every Agent tag into the review queue and require Citations for working notes. Treating them as plain labels risks them drifting into judgements that belong in Verdicts (ADR 0006).

## Decision
- **Tags**: any number per Incident record with a code (Events, every Observation kind, Findings, Indicators, Courses of Action, Relationships, Verdicts, Reference Links, Evidence, Clock Skews). Reference Data is excluded.
  - A Tag is an annotation. It has an Author and is audited, but it has no Review State, no Citations and no part in Support.
  - Tag names equal to a Verdict value are refused.
- **Vocabulary**: system-wide Tags (Admin) and Incident-local Tags (Analysts create them inline; a Lead renames, recolours or deletes them).
  - A built-in system-wide `key` Tag means highlighted.
  - A Tag may carry a colour. A record with a coloured Tag is a Highlight and shows a colour stripe on the Timeline and on lists.
- **Categories**: one per record, optional, from an Admin-managed list kept per record type, and per kind for Observations. A type with an empty list has no Category.
  - Lists are seeded: Event categories from the ATT&CK tactics plus response phases.
  - A retired Category stays on existing records.
  - An Event keeps its `kind`, which describes the source record; Category is the analyst's grouping.
  - Category changes under the rights for editing the record.
- **Rights**: Analyst and above, Agents included, apply and remove Tags. Viewers cannot. A closed Incident refuses tagging (423, ADR 0022).
- **Merge**: the survivor takes the union of both records' Tags, and reversing the Merge removes the ones it added. Differing Categories are a conflicting field that needs a resolution.
- **Leaving the Incident**:
  - The Import Bundle (additive version `2.1`) carries Tags and Category both ways. Unknown Tags become local Tags in the target Incident.
  - STIX `labels` carry the Category and only the Tags flagged exportable (off by default).
  - Timeline exports offer both as columns.
  - Reports do not print Tags.

## Consequences
- Agents can organise work without filling the review queue, and the audit log still shows who tagged what.
- Nothing about the world may be asserted by a Tag. The Verdict-name guard is the only enforcement; the rest is convention.
- Category lists are shared configuration, so changing one affects every Incident.

## Supersedes
None
