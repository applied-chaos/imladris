---
version: 1
slug: "docs-design-mockups-index-html"
primary_target: "docs/design/mockups/index.html"
related_targets: []
---

# Surface brief: imladris v1 app screens

Scope: every v1 web app screen (issue #2), mocked as static HTML under `docs/design/mockups/`. Mode: Operate.

Audience and job: in-house IR analysts and their Lead working a live Incident, often at night; read, record, cite, review. Constraints: WCAG 2.2 AA, air-gapped (self-hosted fonts, no external calls), dark default with light theme for day and print, state never by colour alone, glossary vocabulary only.

## Direction contract

THESIS: Every conclusion is traced like a position: each Citation chain is followed until it ends in Evidence (marked with the fix glyph), and an open half-circle shows where it does not. The user rejected the bearing-plot diagram as hard to read (review 1); the support chain is a plain tree. Refuses the category default of status pills and a blue-accent table as the only expression of trust.

OWN-WORLD: night-adapted chart ground (#0c1622), raised panel (#142131), warm chart-paper text (#dcd5c6), amber (#e9a944) only on actionable elements, chart teal (#5fa3a8) for supports/Supported, red (#d4574a) for refutes/critical, chart-blue (#7fa8e8 night, #2a5aa0 day/paper) for warnings and non-actionable cautions (contained, Unsupported, Restricted), kept clear of amber after the finish review; violet dashed for proposed, pencil-weight hairlines, plotting symbols (fix ⊙, dead-reckoning half-circle, cocked-hat triangle) drawn in SVG as state glyphs, always with a word. Atkinson Hyperlegible Next for UI, Atkinson Hyperlegible Mono for codes, times, hashes. Stable record codes (EV-014, HO-003, FD-007) everywhere. Vocabulary follows STIX 2.1 where an equivalent exists (ADR 0008). Times and hashes right-aligned, tabular. 4px baseline grid. Live monospace status line.

STORY: the analyst sees the Incident's state, opens any claim, sees at a glance whether it is Supported and why, follows Citations to hashed Evidence, and accepts or rejects proposed claims without leaving the flow.

FIRST VIEWPORT: standard shell. Left rail: wordmark, Incident switcher with Incident Status, nav (Overview, Observations, Evidence, Findings, Timeline, Review queue with count, Imports, Report, Members, Incident Status), then a separate global Reference Data link. Top bar: breadcrumbs, search, Author and role. Main work area per screen; right panel (~380px) carries the support chain tree on claim screens, and the Export panel on Timeline export. Primary action is the amber button top of the main area. Bottom status line: readout of the record under the pointer.

FORM: Night Watch, candidate 4 of 7 on the grounded list; seed:7e009be754373312.

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

## Unresolved

- Graph explorer layout algorithm and scale limits (decide in #9).
