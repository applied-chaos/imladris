---
version: 1
slug: "docs-design-mockups-index-html"
primary_target: "docs/design/mockups/index.html"
related_targets: []
---

# Surface brief: imladris app screens (redesign, issue #21)

Scope: every web app screen, mocked as static HTML under `docs/design/mockups/`, plus new states from ADRs 0016, 0017, 0019, 0021, 0023 (markings, Export Ceiling, pending Evidence, 409 compare-and-reapply, live-update banner, review-queue count). Mode: Operate.

Audience and job: in-house IR analysts and their Lead working a live Incident; read, record, cite, review, export. Constraints: WCAG 2.2 AA, self-hosted assets only, light default with a dark theme, Review State, Stance, Verdict, support state and markings never by colour alone, glossary vocabulary only. Craft bar: TheHive 5, DFIR-IRIS, Sentry, PagerDuty, Linear.

## Direction contract

THESIS: imladris looks like the incident-management SaaS analysts already use: a dark top bar for global areas, a per-Incident section nav, a page header, a key-numbers strip, then the work in plain bordered tables and panels. Trust comes from explicit Support badges and Citation lists, not from a bespoke visual metaphor. Refuses the previous Night Watch chart world entirely.

OWN-WORLD: light ground #faf9fc, white panels with 1px #e4e2ea borders and 8px radius, deep aubergine top bar #2b1d38, violet accent #6d28d9 for primary actions, links, focus and selection only; semantic badges (success green, warning amber-orange, danger red, info blue, neutral grey) each with an icon and a word; proposed = dashed grey badge; TLP badges in the FIRST standard colours on black. Inter for UI, JetBrains Mono for codes, hashes, times. Dark theme: #16111d ground, #1f1828 panels.

STORY: the analyst opens an Incident, sees its key numbers and what changed live, opens any claim and reads its Support state and Citations, follows them to Evidence, reviews proposed claims, exports within a ceiling.

FIRST VIEWPORT: top bar (wordmark, Incidents, Review queue with count, Reference Data, Admin, search, theme toggle, user); left Incident nav (code, title, status, sections with count badges); main: page title row with code, markings and primary violet button top right; key-numbers strip; then the table or detail with a right-hand details panel on record screens.

FORM: Incident console (Sentry / PagerDuty), option C of three canon variants shown in the visual companion; seed: none (pinned) "go more generic Saas like - look at similar products in the area such as TheHive"; first screen pinned by the user's pick "C" of the option card "Incident console (Sentry / PagerDuty): dark aubergine top bar for global areas; per-Incident section nav on the left with badge counts; a summary strip of key numbers above each list. Violet accent".

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

## Unresolved

- Graph explorer layout algorithm and scale limits (decide in #9).
