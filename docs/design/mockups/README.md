# imladris v1 mockups

Static HTML mockups of every v1 screen (issue #2). Implementation tickets cite screens by **ID**; an ID never changes or gets reused. If a screen is redesigned, its file is updated in place and the change is noted in the ticket.

Open any file in a browser (fonts and icons are local, so the mockups work offline). Data is synthetic. The visual system is described in [`/DESIGN.md`](../../../DESIGN.md); shared styles are in `assets/imladris.css` and icons and plotting marks in `assets/symbols.svg`.

| ID | Screen | File | Tickets |
|---|---|---|---|
| SCR-INC-LIST | Incident list and New Incident form | [scr-incident-list.html](scr-incident-list.html) | #3 |
| SCR-INC-MEMBERS | Incident membership, roles and Agent tokens | [scr-incident-members.html](scr-incident-members.html) | #3, #7 |
| SCR-INC-STATUS | Incident Status controls and status history | [scr-incident-status.html](scr-incident-status.html) | #13 |
| SCR-EV-LIST | Evidence list | [scr-evidence-list.html](scr-evidence-list.html) | #4, #14 |
| SCR-EV-UPLOAD | Add Evidence, with hashing and provenance | [scr-evidence-upload.html](scr-evidence-upload.html) | #4 |
| SCR-EV-DETAIL | Evidence detail, content preview and Chain of Custody | [scr-evidence-detail.html](scr-evidence-detail.html) | #4 |
| SCR-EV-RESTRICTED | Restricted Evidence as seen by a member who is not named | [scr-evidence-restricted.html](scr-evidence-restricted.html) | #14 |
| SCR-OBS-DETAIL | Observation record with Relationships and Clock Skew | [scr-observation.html](scr-observation.html) | #5, #8, #10 |
| SCR-RECORD-FORM | New Observation form (Exposure shown) and Add Verdict | [scr-record-form.html](scr-record-form.html) | #5, #10 |
| SCR-GRAPH | Relationship graph explorer | [scr-graph.html](scr-graph.html) | #9 |
| SCR-REFDATA | Reference Data: Threat Actors, Intrusion Sets, Attack Patterns and Vulnerabilities | [scr-reference-data.html](scr-reference-data.html) | #10 |
| SCR-FD-LIST | Findings list, filtered to unsupported | [scr-finding-list.html](scr-finding-list.html) | #6 |
| SCR-FD-SUPPORTED | Finding: Supported, with support chain | [scr-finding-supported.html](scr-finding-supported.html) | #6 |
| SCR-FD-UNSUPPORTED | Finding: Unsupported, with broken chains listed | [scr-finding-unsupported.html](scr-finding-unsupported.html) | #6 |
| SCR-FD-REFUTED | Finding: refuted by a Citation | [scr-finding-refuted.html](scr-finding-refuted.html) | #6 |
| SCR-REVIEW | Review queue for proposed claims | [scr-review-queue.html](scr-review-queue.html) | #7 |
| SCR-TIMELINE | Timeline with filters, saved filters and Columns | [scr-timeline.html](scr-timeline.html) | #8 |
| SCR-TIMELINE-EXPORT | Timeline export: PDF report, CSV, JSON, STIX 2.1 bundle | [scr-timeline-export.html](scr-timeline-export.html) | #8 |
| SCR-IMPORT | Import detail and rollback | [scr-import.html](scr-import.html) | #11 |
| SCR-MERGE | Merge flow for duplicate Observations | [scr-merge.html](scr-merge.html) | #12 |
| SCR-REPORT | Incident Report preview, print and export | [scr-report.html](scr-report.html) | #15 |
| SCR-RETENTION | Retention Period and Purge (Admin) | [scr-retention-purge.html](scr-retention-purge.html) | #16 |

## Conventions the screens share

- Shell: Incident rail (switcher with Incident Status, nav), top bar (breadcrumbs, search, Author and role), main work area, optional right panel, monospace status line showing the record under the pointer.
- Every record shows its stable code (EV-014, HO-003, FD-007). Codes, times and hashes use the mono face; times in tables are right-aligned UTC.
- Support state uses plotting marks: fix = Supported, open half-circle = Unsupported or a proposed link, triangle = refuted. State always has a glyph and a word, never colour alone.
- `proposed` claims are dashed and violet; agent Authors carry the agent icon.
- Amber marks only things you can act on.
- Vocabulary follows STIX 2.1 where an equivalent exists (ADR 0008); Relationship types are lowercase-hyphenated.
- The `SCR-…` tag in the bottom-right corner is mockup-only.
