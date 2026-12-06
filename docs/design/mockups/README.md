# imladris mockups

Static HTML mockups of every web UI screen (issue #2, redesigned in issue #21). Implementation tickets cite screens by **ID**; an ID never changes or gets reused. If a screen is redesigned, its file is updated in place and the change is noted in the ticket. [`index.html`](index.html) lists every screen with links.

Serve the folder over HTTP (for example `python3 -m http.server` here) and open `index.html`: icons come from an SVG sprite, which browsers refuse to load from `file://`. Fonts and icons are local, so the mockups work offline. Data is synthetic. Every screen has a theme toggle in the top bar (light is the default); add `?theme=dark` to a URL to open it dark. The visual system is described in [`/DESIGN.md`](../../../DESIGN.md); shared styles are in `assets/imladris.css`, icons in `assets/icons.svg`.

| ID | Screen | File | Web UI tickets |
|---|---|---|---|
| SCR-SHELL | App shell: top bar, Incident nav, page header, theme toggle (as drawn on every screen; cite this file as the reference) | [scr-finding-supported.html](scr-finding-supported.html) | #45 |
| SCR-INC-LIST | Incident list and New Incident form (default markings) | [scr-incident-list.html](scr-incident-list.html) | #45, #52 |
| SCR-INC-OVERVIEW | Incident Overview: key numbers, live-update banner, needs attention, activity | [scr-incident-overview.html](scr-incident-overview.html) | #45, #53 |
| SCR-INC-MEMBERS | Incident membership, roles and Agent tokens | [scr-incident-members.html](scr-incident-members.html) | #45 |
| SCR-INC-STATUS | Incident Status, status history and the closed read-only state | [scr-incident-status.html](scr-incident-status.html) | #51 |
| SCR-EV-LIST | Evidence list, uploads in progress, pending and failed Evidence | [scr-evidence-list.html](scr-evidence-list.html) | #46 |
| SCR-EV-UPLOAD | Add Evidence: upload path, hashing, markings, restriction | [scr-evidence-upload.html](scr-evidence-upload.html) | #46, #52 |
| SCR-EV-DETAIL | Evidence detail, content preview, verify and Chain of Custody | [scr-evidence-detail.html](scr-evidence-detail.html) | #46 |
| SCR-EV-RESTRICTED | Restricted Evidence as seen by a member who is not named | [scr-evidence-restricted.html](scr-evidence-restricted.html) | #46 |
| SCR-EV-REDACT | Restricted Evidence for a Lead: named members and Create redaction | [scr-evidence-redact.html](scr-evidence-redact.html) | #46 |
| SCR-MARKINGS | TLP/PAP display and editing, Lead loosening | [scr-markings.html](scr-markings.html) | #52 |
| SCR-OBS-LIST | Observations list | [scr-observation-list.html](scr-observation-list.html) | #47 |
| SCR-OBS-DETAIL | Observation record with Relationships, Verdicts and Clock Skew | [scr-observation.html](scr-observation.html) | #47, #48, #50 |
| SCR-RECORD-FORM | New Observation form (Exposure shown) and Add Verdict | [scr-record-form.html](scr-record-form.html) | #47, #48 |
| SCR-MERGE | Merge flow for duplicate Observations | [scr-merge.html](scr-merge.html) | #47 |
| SCR-GRAPH | Relationship graph explorer | [scr-graph.html](scr-graph.html) | #47 |
| SCR-REFDATA | Reference Data: Threat Actors, Intrusion Sets, Attack Patterns, Vulnerabilities | [scr-reference-data.html](scr-reference-data.html) | #47 |
| SCR-FD-LIST | Findings list, filtered to unsupported | [scr-finding-list.html](scr-finding-list.html) | #48 |
| SCR-FD-SUPPORTED | Finding: Supported, with support chain | [scr-finding-supported.html](scr-finding-supported.html) | #48 |
| SCR-FD-UNSUPPORTED | Finding: Unsupported, with broken chains listed | [scr-finding-unsupported.html](scr-finding-unsupported.html) | #48 |
| SCR-FD-REFUTED | Finding: refuted by a Citation | [scr-finding-refuted.html](scr-finding-refuted.html) | #48 |
| SCR-REVIEW | Review queue for proposed claims | [scr-review-queue.html](scr-review-queue.html) | #48 |
| SCR-CONFLICT | Save conflict (409): compare and reapply | [scr-conflict.html](scr-conflict.html) | #53 |
| SCR-TIMELINE | Timeline with filters, saved filters, Columns and live updates | [scr-timeline.html](scr-timeline.html) | #50, #53 |
| SCR-TIMELINE-NARRATIVE | Timeline narrative view: day groups, quiet gaps, range bars, status milestones, Highlights, Event side panel; badges only where a row differs from Accepted and the Incident default marking | [scr-timeline-narrative.html](scr-timeline-narrative.html) | #90, #112 |
| SCR-TIMELINE-EXPORT | Timeline export with Export Ceiling and records left out | [scr-timeline-export.html](scr-timeline-export.html) | #50, #52 |
| SCR-IMPORT | Imports, Import detail and rollback | [scr-import.html](scr-import.html) | #49 |
| SCR-EXPORTS | Incident exports: STIX 2.1 and Import Bundle | [scr-exports.html](scr-exports.html) | #52 |
| SCR-REPORT | Incident Report preview, approval and export | [scr-report.html](scr-report.html) | #51, #52 |
| SCR-RETENTION | Retention Period and Purge (Admin) | [scr-retention-purge.html](scr-retention-purge.html) | #51 |
| SCR-SETTINGS | System settings (Admin): default markings and limits | [scr-settings.html](scr-settings.html) | #45, #52 |

Tickets are the Web UI tickets under #20 (the Laravel rebuild). The v1 tickets #3 to #16 cited the earlier design.

## Conventions the screens share

- Shell: dark top bar for global areas (Incidents, Review queue with count, Reference Data, Admin), search, theme toggle and user; on Incident screens a left nav with the Incident switcher (code, title, Incident Status, default markings) and sections with counts. Global screens have no left nav.
- Page header: breadcrumbs, then the h1 with the record code inside it, a meta line of badges, and actions on the right with at most one primary (violet) button.
- Lists: optional key-numbers strip, a toolbar of filters, then a bordered table. Codes, hashes and times are mono with tabular figures; number and time columns are right-aligned.
- State is never colour alone. Support, Review State, Stance, Verdict, Incident Status, Evidence status and job status are badges with an icon and a word; Proposed is a dashed badge.
- Markings are TLP 2.0 / PAP badges in the FIRST colours on black, always with the words. An inherited marking is an outlined badge; an override is solid.
- Destructive actions are red outlined buttons; only Purge is a filled red button.
- Vocabulary follows the glossary and STIX 2.1 where an equivalent exists (ADR 0008); Relationship types are lowercase-hyphenated.
- The `SCR-…` tag in the bottom-right corner is mockup-only.
