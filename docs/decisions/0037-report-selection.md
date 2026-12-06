# Decision: Report content is selected at generation and only narrows

Status: accepted
Date: 2026-12-06

## Context
`ReportBuilder::build()` puts every accepted, Supported Finding and Event of an Incident into the Report. Real Incidents have hundreds of Events, and a Lead needs to decide which of them tell the story. A Report is an immutable snapshot, and its value is that every statement traces to Evidence.

## Decision
- **Selection step at generation**: generating a Report first lists every eligible item (accepted and Supported, within the Export Ceiling) by section: Findings, Events, Indicators, Actions taken, Outstanding actions.
  - Every section is ticked by default except Events. Events default to the Highlighted ones (a coloured Tag, ADR 0036) when the Incident has any, and otherwise to all of them.
  - Quick selections: by Tag, by saved filter, all and none per section.
  - The step is prefilled from the previous Report's choices.
- **Narrow only**: selection never includes an item that is not eligible.
- **Cited but excluded**: an excluded item that an included Finding cites still appears in that Finding's footnotes, and the selection step warns about it.
- **Stored with the Report**: the Report keeps its selection (the excluded codes, Finding order and Event layout) in its snapshot, and it is audited. `omitted` gains `excluded_by_selection`.
  - The content never changes after generation. To change the selection, regenerate.
- **Layout per Report**: the Lead chooses whether Events are one chronological table with a Category column or are grouped under Category headings. Findings follow the order set in the selection step.

## Consequences
- Highlighting during the investigation is how the report timeline gets built.
- Generating takes one more step. The defaults keep it to one click when nothing needs changing.
- A Report can leave out something a reader might expect. The `omitted` counts and the audit trail show that it did.

## Supersedes
None
