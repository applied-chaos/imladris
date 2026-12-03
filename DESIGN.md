---
name: imladris
description: A night-adapted incident record where every conclusion is traced to the Evidence that supports it.
colors:
  ground: "#0c1622"
  panel: "#142131"
  panel-2: "#1a2a3d"
  inset: "#09111a"
  rule: "rgba(220, 213, 198, 0.12)"
  rule-strong: "rgba(220, 213, 198, 0.24)"
  text: "#dcd5c6"
  text-strong: "#f1ebdf"
  muted: "#9aa3ad"
  action: "#e9a944"
  action-ink: "#1b1204"
  action-hover: "#f3bd62"
  supports: "#5fa3a8"
  supports-wash: "rgba(95, 163, 168, 0.14)"
  refutes: "#ea7a6d"
  refutes-wash: "rgba(212, 87, 74, 0.14)"
  proposed: "#b8a7d9"
  proposed-wash: "rgba(184, 167, 217, 0.12)"
  warn: "#7fa8e8"
  plot: "rgba(220, 213, 198, 0.16)"
  ground-day: "#f4f1ea"
  panel-day: "#fbf9f4"
  panel-2-day: "#ece7dc"
  inset-day: "#ffffff"
  rule-day: "rgba(20, 33, 49, 0.14)"
  rule-strong-day: "rgba(20, 33, 49, 0.28)"
  text-day: "#1f2a36"
  text-strong-day: "#0c1622"
  muted-day: "#56616d"
  action-day: "#9a5d00"
  action-ink-day: "#ffffff"
  action-hover-day: "#7d4b00"
  supports-day: "#1f6f75"
  supports-wash-day: "rgba(31, 111, 117, 0.10)"
  refutes-day: "#b0392c"
  refutes-wash-day: "rgba(176, 57, 44, 0.09)"
  proposed-day: "#5d4a8c"
  proposed-wash-day: "rgba(93, 74, 140, 0.09)"
  warn-day: "#2a5aa0"
  plot-day: "rgba(20, 33, 49, 0.14)"
typography:
  wordmark:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.25rem"
    fontWeight: 700
    letterSpacing: "-0.01em"
  headline:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 700
    lineHeight: 1.33
    letterSpacing: "-0.01em"
  title:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 700
    lineHeight: 1.5
  title-sm:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 700
    lineHeight: 1.43
  body:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: 1.4286
    fontFeature: "tnum"
  body-sm:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.8125rem"
    fontWeight: 400
    lineHeight: 1.4286
  label:
    fontFamily: "Atkinson Hyperlegible Next, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 700
  code:
    fontFamily: "Atkinson Hyperlegible Mono, ui-monospace, monospace"
    fontSize: "0.92em"
    fontWeight: 700
    letterSpacing: "-0.04em"
  mono-xs:
    fontFamily: "Atkinson Hyperlegible Mono, ui-monospace, monospace"
    fontSize: "0.75rem"
    fontWeight: 400
    letterSpacing: "-0.04em"
rounded:
  hair: "1px"
  paper: "2px"
  sm: "3px"
  count: "10px"
  badge: "11px"
  chip: "13px"
spacing:
  u: "4px"
  "2": "8px"
  "3": "12px"
  "4": "16px"
  "5": "20px"
  "6": "24px"
  "8": "32px"
  "10": "40px"
  rail: "232px"
  aside: "380px"
components:
  button-primary:
    backgroundColor: "{colors.action}"
    textColor: "{colors.action-ink}"
    typography: "{typography.label}"
    rounded: "{rounded.sm}"
    padding: "0 12px"
    height: "32px"
  button-primary-hover:
    backgroundColor: "{colors.action-hover}"
    textColor: "{colors.action-ink}"
  button-default:
    backgroundColor: "transparent"
    textColor: "{colors.text-strong}"
    rounded: "{rounded.sm}"
    padding: "0 12px"
    height: "32px"
  button-default-hover:
    backgroundColor: "{colors.panel-2}"
  button-danger:
    backgroundColor: "transparent"
    textColor: "{colors.refutes}"
    rounded: "{rounded.sm}"
    height: "32px"
  button-danger-hover:
    backgroundColor: "{colors.refutes-wash}"
  button-purge:
    backgroundColor: "{colors.refutes}"
    textColor: "{colors.ground}"
    typography: "{typography.label}"
    rounded: "{rounded.sm}"
    padding: "0 12px"
    height: "32px"
  button-purge-hover:
    backgroundColor: "{colors.refutes-wash}"
    textColor: "{colors.refutes}"
  button-quiet:
    backgroundColor: "transparent"
    textColor: "{colors.action}"
    rounded: "{rounded.sm}"
    height: "32px"
  button-sm:
    height: "26px"
    padding: "0 8px"
  input:
    backgroundColor: "{colors.inset}"
    textColor: "{colors.text-strong}"
    rounded: "{rounded.sm}"
    padding: "0 12px"
    height: "32px"
  chip:
    backgroundColor: "transparent"
    textColor: "{colors.text}"
    rounded: "{rounded.chip}"
    padding: "0 10px"
    height: "26px"
  chip-pressed:
    backgroundColor: "{colors.panel-2}"
    textColor: "{colors.text-strong}"
  review-proposed:
    backgroundColor: "{colors.proposed-wash}"
    textColor: "{colors.proposed}"
    rounded: "{rounded.badge}"
    padding: "0 8px"
    height: "22px"
  status:
    backgroundColor: "transparent"
    rounded: "{rounded.sm}"
    padding: "0 8px"
    height: "22px"
  nav-item-active:
    backgroundColor: "{colors.panel-2}"
    textColor: "{colors.text-strong}"
    rounded: "{rounded.sm}"
    padding: "8px"
  panel:
    backgroundColor: "{colors.panel}"
    rounded: "{rounded.sm}"
    padding: "16px"
  status-line:
    backgroundColor: "{colors.inset}"
    textColor: "{colors.muted}"
    typography: "{typography.mono-xs}"
    height: "28px"
---

# Design System: imladris

## Overview

**Creative North Star: "Night Watch"**

imladris is a navigator's chart table at night. The ground is dark chart blue, text is warm chart paper, and every claim is traced like a position: a Finding's Citations are followed down a plain support tree until each branch ends in Evidence, marked with a fix (circle and dot), or does not, marked with an open dead-reckoning half-circle. Refutation is a cocked-hat triangle; a `proposed` claim is a dashed ring. These plotting marks are the system's signature and always travel with a word.

Screens are dense, calm and keyboard-first, built for hours in a dim incident room. One shell holds everything: left rail, top bar, main work area, an optional 380px right panel for the support tree or Export panel, and a live monospace status line along the bottom. Amber is reserved for what can be acted on; teal, red, lavender and chart blue carry Stance, Review State and support state. Depth is tonal (ground, panel, inset), separated by pencil-weight hairlines, not shadows.

Night is the default theme. A light "day" theme exists for daytime work and is what the Incident Report and Timeline export render in, because they print.

**Key Characteristics:**
- Night-adapted dark default, warm paper text, light theme for day and print.
- Amber on actionable elements only; state colour always paired with a glyph and a word.
- Plotting-symbol state glyphs (fix, dead reckoning, cocked hat, dashed ring) drawn in SVG.
- Stable record codes (EV-014, HO-003, FD-007) in bold mono wherever a record is named.
- Times, hashes and counts in tabular mono, right-aligned, including time columns.
- 4px grid; 32px controls; 40px table rows; hairline rules for structure.

## Colors

A low-chroma blue-black chart ground with warm paper text, one amber action voice, and four semantic state hues that never appear without a glyph and a word. Both themes are defined token-for-token; `-day` tokens are the `[data-theme="light"]` values of the same roles.

### Primary
- **Lantern Amber** (`action`): buttons, links, focus ring, selection, checkbox and radio accent, the selected support-tree node. Nothing decorative is amber. Hover lifts to **Bright Lantern** (`action-hover`); text on amber uses **Amber Ink** (`action-ink`). Day theme darkens to a burnt amber (`action-day`) so it holds contrast on paper.

### Secondary (semantic state)
- **Chart Teal** (`supports`, wash `supports-wash`): the `supports` Stance and the Supported state; done steps in a stepper; the hash-verified line on upload; highlighted cited lines in the Evidence preview.
- **Chart Red** (`refutes`, wash `refutes-wash`): the `refutes` Stance, refuted Findings, `open` Incident Status, destructive buttons (outlined; filled only for Purge), field errors and inline errors, the rollback panel.
- **Pencil Lavender** (`proposed`, wash `proposed-wash`): `proposed` Review State everywhere; always paired with a dashed border or dashed line.
- **Chart Blue** (`warn`): the caution hue, deliberately not amber so amber stays on actions. Unsupported (open chain end), Restricted Evidence, `contained` Incident Status, warning callouts and inline warnings, the reason beside a disabled action or unavailable option, Clock Skew notes, the current step of a stepper, gaps in a citation path, and the pending and no-Evidence text in the Incident Report. Day theme deepens it (`warn-day`) to hold contrast on paper.

### Neutral
- **Night Chart** (`ground`): the page and top bar.
- **Raised Panel** (`panel`): rail, right panel, panels, filter bars, callouts, popovers.
- **Panel Lift** (`panel-2`): hover, pressed chip, current nav item, selected row, Timeline span rows.
- **Well** (`inset`): inputs, the status line, support-tree nodes, Evidence preview, graph canvas, report paper.
- **Chart Paper** (`text`) and **Bright Paper** (`text-strong`): body text and headings, record codes, values.
- **Faded Pencil** (`muted`): labels, hints, column headers, secondary metadata.
- **Hairline** (`rule`) and **Hard Hairline** (`rule-strong`): every divider and border; `rule-strong` for control borders and table header rules.
- **Graph Ring** (`plot`): concentric distance rings behind the relationship graph.

### Named Rules
**The Lantern Rule.** Amber marks only what the user can act on: primary buttons, links, focus, selection, form-control accents. A static label, decoration or warning is never amber; caution is chart blue.

**The Red Hand Rule.** A destructive action is chart red, never amber: amber invites action, red warns about it. Reversible or recoverable destruction (Reject, Roll back Import, revoke) is the outlined Danger button. The filled red Purge button is reserved for the one irreversible hard delete, sits apart from the main work column, and stays disabled until the user types the record code exactly, with the reason stated beside it.

**The Glyph-and-Word Rule.** Stance, Review State, Verdict and support state each render as glyph + word in their hue. Colour is the third signal, never the only one.

**The Dashed Means Unchecked Rule.** A dashed border, dashed edge or dashed ring means `proposed`. Solid lines mean accepted or system-owned. A dashed outline in chart blue (Restricted Evidence) or `rule-strong` (empty state, drop zone, time gap) marks absence, never acceptance.

## Typography

**Display Font:** none; the system has no display role.
**Body Font:** Atkinson Hyperlegible Next (with system-ui, sans-serif), self-hosted woff2, variable 200-800.
**Label/Mono Font:** Atkinson Hyperlegible Mono (with ui-monospace, monospace), self-hosted.

**Character:** One legibility-first family in two cuts. The sans carries interface and prose; the mono carries anything an analyst copies or compares (codes, hashes, times, counts), pulled in to -0.04em so codes read as words.

### Hierarchy
- **Headline** (700, 1.5rem, 1.33, -0.01em): the page title, once per screen.
- **Title** (700, 1rem, 1.5): section headings and fieldset legends.
- **Title small** (700, 0.875rem, 1.43): panel and subsection heads.
- **Body** (400, 0.875rem, 1.4286, tabular figures): all running UI text; paragraphs capped at 72ch.
- **Body small** (400, 0.8125rem): breadcrumbs, the user line, secondary rows.
- **Label** (700, 0.75rem, muted): field labels, table column headers, fact labels. Sentence case.
- **Code** (mono 700, text-strong, -0.04em): stable record codes, never wrapped.
- **Mono small** (mono 400, 0.75rem, -0.04em): hashes, excerpts, the status line, counts.
- **Wordmark** (700, 1.25rem, -0.01em): `imladris`, lower case, rail top.

### Named Rules
**The Copyable-Is-Mono Rule.** If an analyst might copy, compare or sort it (record code, hash, timestamp, count, account, path), it is mono with tabular figures; numbers and time columns in tables are right-aligned, header included.

**The Code-On-The-Title Rule.** A record screen's h1 leads with the record's code in bold mono (`FD-007 Initial access was via…`). There is no separate id line or kicker above or below the title.

**The Sentence Case Rule.** Labels and headers are sentence case. The only text transform in the system is the lowercase Incident Status token, which matches the stored value.

## Layout

A fixed application shell on a 4px grid (`u`). Grid columns: rail (232px) and work area; rows: top bar (48px), work, status line (28px). The rail holds wordmark, Incident switcher, Incident nav, then a separated global nav (Reference Data) pinned to the bottom. The work area is one scrolling main column (24px padding, 24px gap between blocks), optionally split with a 380px right panel (20px padding, panel background, left hairline) for the support tree, review detail or Export panel. The graph explorer drops main padding to give the canvas full bleed.

Controls are 32px (small 26px); chips 26px; badges 22px; table rows are about 40px (10px vertical cell padding). Spacing steps used: 4, 8, 12, 16, 20, 24, 32, 40. Page heads put the title left (record screens lead it with the mono code) and actions right; a fact strip (hairline above and below, 32px gaps) follows. Two-column forms use a 1fr 1fr grid with 16px row and 24px column gaps, capped near 880px.

`main` and the right panel are positioning contexts (`position: relative`), so popovers and overlays anchor to the scrolling region they belong to, not the page.

The shell is a desktop layout with one breakpoint: below 1360px (`max-width: 1359px`) claim tables drop secondary columns rather than wrap or scroll. Finding screens drop the sha256 column of the Citations table; SCR-REVIEW drops Kind and Import from the proposed-claims table. Drop only columns whose value is reachable elsewhere (the support tree, the status line, the record itself).

### Named Rules
**The One Shell Rule.** Every Incident screen uses the same rail, top bar and status line. The status line always reads out the record under the pointer or in focus, in mono.

## Elevation & Depth

Flat and tonal. Depth comes from three surface steps (ground, panel, inset) and hairline borders. Resting surfaces carry no shadow. Shadow is reserved for things that float above the page.

### Shadow Vocabulary
- **Float** (`box-shadow: 0 8px 24px rgba(0,0,0,.45)`): popovers that overlay content, such as the Columns popover.
- **Sheet** (`box-shadow: 0 8px 24px rgba(0,0,0,.35)`): the on-screen report paper; removed in print.
- **Selection ring** (`box-shadow: 0 0 0 1px` action, or `inset 0 0 0 1px` rule-strong): doubles a border to mark the selected tree node or current nav item. A ring, not a lift.

### Named Rules
**The Flat Until It Floats Rule.** Panels, cards, tables and callouts never take a drop shadow. Only an element that overlays other content gets Float.

## Shapes

Near-square. Controls, panels, inputs, callouts, nodes and the status badge share a 3px radius (`sm`); paper and previews use 2px. Pills exist only for filter chips (13px), Review State badges (11px) and the rail's Review queue count (10px). Status dots and stepper dots are 6-8px circles. Borders are 1px hairlines; 2px appears only as the tab underline, the stepper's top rule and the Timeline time-gap rail. Icons are 1.75-stroke line drawings on a 24px grid; state glyphs are 1.5-stroke on 16px.

## Components

### Buttons
Compact, bordered, quiet until they matter.
- **Shape:** 3px radius, 32px tall, 12px horizontal padding, bold 0.8125rem label, optional 14px icon at 8px gap.
- **Primary:** amber fill, amber-ink text. One per view, at the top of the main area (or full-width at the foot of the Export panel).
- **Default:** transparent with `rule-strong` border and text-strong label; hover fills `panel-2` and borders with `muted`.
- **Danger:** red border and text; hover adds `refutes-wash`. For any destructive action that can be undone or superseded.
- **Purge:** red fill with `ground` ink (6.5:1 night, 5.4:1 day), bold label with the record code (`Purge INC-0019`), 14px `i-x`; hover drops to `refutes-wash` with red text. One per system, Admin only, behind typed confirmation (The Red Hand Rule).
- **Quiet:** borderless amber text for inline secondary actions.
- **Disabled:** full opacity, `rule` border, muted text, not-allowed cursor; a disabled action states why nearby in chart blue.
- **Focus:** 2px amber outline, 2px offset, everywhere.
- Transitions: background and border at 160ms ease-out; all motion off under `prefers-reduced-motion`.

### Chips
- **Style:** 26px pill, `rule-strong` border, 0.75rem text.
- **State:** pressed fills `panel-2` with a `text` border. Active filter chips show `Facet: **value**` with an `i-x` icon and an aria-label naming what removal does.

### Cards / Containers
- **Panel:** `panel` fill, hairline border, 3px radius, head row 12px/16px over a hairline, body 16px. Never nested inside another panel.
- **Callout:** panel fill, 16px icon, border tinted by state (warn in chart blue, refutes with wash, proposed dashed with wash).
- **Empty state:** dashed `rule-strong` border, centred muted text, 40px padding.

### Inputs / Fields
- **Style:** `inset` well, `rule-strong` border, 3px radius, 32px; textarea min 88px. Label above in Label style, hint below in muted 0.75rem.
- **Hover:** border to `muted`. **Focus:** amber outline. **Error:** red border with red hint text.
- Checkboxes, radios and range inputs use native controls with `accent-color` amber.

### Tables
- **Rows:** about 40px (10px/8px cell padding), hairline row rules, `rule-strong` under the header; header in Label style; hover a 3% paper tint, selected `panel-2`.
- **Numeric and time columns:** mono, tabular, right-aligned, header and cells alike.
- **Sort:** the sorted header turns `text` and carries a 12px arrow (`i-sort-asc` / `i-sort-desc`, 1.75 stroke) drawn as a `currentColor` CSS mask, so it follows the header colour in both themes. `aria-sort` drives it; no text arrows.
- **Row states:** see Domain marks.

### Navigation
- **Rail nav:** 8px padded rows, 3px radius; hover `panel-2`; current page `panel-2`, bold, with an inset `rule-strong` ring. The Review queue count is a dashed lavender mono pill, 10px radius, min 22px wide (it counts `proposed` claims).
- **Tabs:** bold muted labels, 24px apart, 2px `text-strong` underline on the current tab, mono count after the label.
- **Breadcrumbs:** muted 0.8125rem links; the current record in mono text-strong.

### Domain marks
- **Mark:** glyph (14px) + word in the state hue: supports (tick), refutes (cross), Supported (fix), unsupported (dead reckoning), refuted (cocked hat), `proposed` (dashed ring), Restricted (lock).
- **Review State badge:** 22px pill; `proposed` is dashed lavender on wash; `rejected` is muted and struck through.
- **Incident Status:** 22px square-cornered badge, lowercase word after a 6px dot in the status hue (open red, contained chart blue, eradicated and recovered teal, closed muted).
- **Confidence:** three 4x12px bars, filled `text-strong` for low, med, high, with the word beside them.
- **Table row states:** `proposed` rows on lavender wash; tombstoned rows muted and struck through; selected rows on `panel-2`.

### Support tree (signature)
The answer to "why do we believe this?". A plain indented tree in the right panel: 1px `muted` elbow connectors, the Finding as the bold root node, each node a well-coloured 3px box with kind label, record code and one-line label. A `proposed` node and its connector are dashed lavender; the selected node takes the amber ring. Each branch closes with an end marker in bold 0.75rem: fix + "ends in Evidence" in teal, dead reckoning in chart blue for an open end, dashed ring in lavender for an unreviewed link, cross or cocked hat in red for a refutation.

### Status line
28px mono strip on `inset` across the full width, muted with bold `text-strong` record codes, live region, right-aligned summary. It always reports the record in focus.

### To promote from page-local to shared
These patterns are proven in the mockups but still defined per page (several duplicated verbatim). Implementation must build each once as a shared component with these behaviours:
- **Stepper** (`.steps`, SCR-MERGE, SCR-INCIDENT-STATUS): equal columns with a 2px top rule; done steps teal with a filled dot, current step chart-blue rule with text-strong name (`aria-current="step"`), later steps muted with an open ring; optional mono time.
- **Definition list** (`dl.meta`, SCR-EVIDENCE-DETAIL, SCR-EVIDENCE-RESTRICTED, report): auto/1fr grid, muted terms, text-strong values, hashes allowed to break.
- **Restricted notice** (`.locked`, SCR-EVIDENCE-RESTRICTED): dashed chart-blue border on panel, 32px lock, list of what remains visible (existence and hash).
- **Evidence preview** (`.preview`, SCR-EVIDENCE-DETAIL): scrollable well, mono 0.75rem lines with right-aligned muted line numbers, cited lines on `supports-wash` with a teal cite tag.
- **Timeline** (`.tl`, SCR-TIMELINE, SCR-TIMELINE-EXPORT): table with a 32px left rail (1px line, 9px tick per Event, 3px bar for spans, 2px dashed for time gaps with a dashed note), mono day rows on panel, right-aligned mono time with original time and a chart-blue Clock Skew note, span rows on `panel-2` with a mini duration bar.
- **Report paper** (`.paper` and its `@media print` block, SCR-REPORT): A4 sheet on `inset`, Sheet shadow on screen, 2px radius; meta grid, mono footnote superscripts (red for refuting), footnote list with hash and Stance; pending meta and no-Evidence notes in chart blue; the sheet uses its own px print scale (12.5px body, 24px title, 15px heads, 11px meta and footnotes, 10px superscripts) that has not been reconciled with the rem ramp; print hides the shell and toolbar, sets `@page` A4 with zero margin and 18mm sheet padding, drops border and shadow. Uses the day theme.
- **Relationship graph** (`.g`, `.g-node`, `.g-edge`, `.g-el`, SCR-GRAPH, SCR-OBSERVATION): SVG on the `inset` canvas, graph rings in `plot`, nodes panel-filled with 1.5 `text` stroke (selected 2.25 text-strong plus dotted selection ring), edges 1.25 muted, the selected edge 2.5 `text-strong` (keeping its dash when `proposed`), `proposed` edges dashed lavender, edge labels mono with a ground-coloured halo. Layout algorithm and scale limits are still open (#9).
- **Graph expand handle** (`.g-exp`, SCR-GRAPH): 9px-radius `panel-2` circle with a 1.25 `text` stroke and a 1.5 `text-strong` plus, a sans 0.75rem `+N` count beside it; an SVG `role="button"` whose label names the node and how many nodes it adds.
- **Depth control** (`.depth`, SCR-GRAPH): Label-style "Depth" then a non-wrapping chip row (`aria-pressed`, `1 hop`, `2 hops`) and a muted mono 0.75rem count line; a `role="group"` named Neighbourhood depth.
- **Record form** (`.form`, `.fieldset`, `.grid2`, `.actions`, SCR-RECORD-FORM, SCR-EVIDENCE-UPLOAD): a 24px-gap column capped at 880px (`.form--aside` 16px in the right panel); borderless fieldsets with a Title-style legend (optional muted count) and 12-16px field gaps; `.grid2` is 1fr 1fr at 16px row and 24px column gaps; `.actions` is a button row with 8px gaps above a hairline with 16px top padding. The two pages differ only in fieldset gap (12px vs 16px); settle one.
- **Footer action pair** (`.actions` in SCR-REVIEW-QUEUE): a different pattern under the same name: two equal-width buttons, centred labels, 8px gap, no hairline. Name it apart from the form `.actions` when promoting.
- **Mode choice cards** (`.mode`, SCR-RECORD-FORM, SCR-EVIDENCE-UPLOAD): two-column 12px-gap grid of bordered `panel` cards (12px/16px padding), native amber radio, bold text-strong title over a muted description; checked card takes a `text-strong` border on `panel-2`. Used for Upload vs Register by hash. Defined verbatim twice.
- **Record type picker** (`.types`, SCR-RECORD-FORM): five equal columns of 40px `panel` tiles (`rule-strong` border, 3px) with visually hidden radios; checked tile `text-strong` border on `panel-2`, bold; amber focus outline on the tile. Wraps to 132px-min auto-fill below 1360px.
- **Segmented control** (`.seg`, SCR-RECORD-FORM): joined 32px `inset` segments with collapsed borders, outer corners 3px, 0.8125rem label with an optional 14px glyph (Stance); checked segment `panel-2`, `text-strong` border, bold.
- **Verdict choice** (`.verd`, SCR-RECORD-FORM): two-column 8px-gap grid of separate 32px `inset` options, 14px glyph in refutes red plus word; checked as `.seg`. Separate tiles, not joined.
- **Inline error** (`.inline-err`, SCR-RECORD-FORM): 8px/12px box on `refutes-wash` with a red hairline and 3px radius, 14px red glyph top-aligned, 0.8125rem text. A block-level error inside a form, distinct from the field hint error and the panel-level callout.
- **Citation row editor** (`.cite`, SCR-RECORD-FORM): one Citation as a 1.4fr/auto/1fr grid of fields (target, Stance, locator) aligned to the bottom, 12px padding on `inset` with a hairline, 3px; `.cite--aside` stacks to one column; two columns below 1360px. Distinct from SCR-MERGE's `.cite-grid` (two-column comparison) and SCR-EVIDENCE-DETAIL's `.cite-tag`.
- **Reliance line** (`.reliance`, SCR-REVIEW-QUEUE): a field hint in chart blue led by the 14px dead-reckoning glyph, naming what a decision would leave unsupported and linking the dependent Finding by code (`Rejecting VD-006 flags 1 Finding that relies on it: FD-008`).
- **Key-value list** (`.kv`, SCR-RETENTION): compact 0.8125rem auto/1fr grid with 4px/12px gaps, muted terms, `text` values allowed to break anywhere. Lighter than `dl.meta` (text, not text-strong, values; smaller type); reconcile or keep as the compact variant.
- **Removal manifest** (`.rm`, SCR-RETENTION): unstyled 0.8125rem list, 8px gaps, each line a 14px glyph plus bold lead and detail, grouped under "Removed for good" (red cross) and "Kept as a tombstone" (teal tick).
- **Purge button** (`.btn--purge`, SCR-RETENTION): see Buttons. Currently page-local, with an undefined `--bg` ink; build it on the shared button with `ground` ink.
- **Numeric and time columns** (`.table th.num, .table td.num` override, SCR-INCIDENT-LIST, SCR-EVIDENCE-LIST, SCR-EVIDENCE-DETAIL, SCR-EVIDENCE-RESTRICTED, SCR-INCIDENT-MEMBERS, SCR-REFERENCE-DATA; plus `.tl .tm` on Timeline screens): headers right-align with their cells and figures are tabular. The shared `.num` covers cells only; fold the header into it.
- **Support tree** (`.tree`, `.node`, `.end--*`, the three Finding screens and SCR-REVIEW): as described above, plus the flat variant without connectors. Defined verbatim four times.
- **Support rule** (`.rule`, the three Finding screens and SCR-REVIEW): the one-sentence definition of Supported above the tree, text-strong 0.875rem paragraph ending in a "How support works" link that opens the `.how` disclosure.
- **How support works** (`.how`, `.grp`, the three Finding screens): a `details` disclosure explaining the end markers with inline 14px glyphs, and bold group heads (`.grp`) with a muted qualifier for tree groups such as Refutes.
- **Citations table** (`.cit`, the three Finding screens): Code, Stance, Target and locator, Review State, Author, sha256; target column capped at 26ch with the excerpt ellipsed on one line; sha256 drops below 1360px.
- **Proposed-claims table** (SCR-REVIEW): checkbox column with amber `accent-color`, claim text capped at 34ch, tighter 6px cell inset, bulk bar with a chart-blue reason; Kind and Import drop below 1360px.
- **Columns popover** (`.pop`, `.grip`, SCR-TIMELINE, SCR-TIMELINE-EXPORT): 336px panel with Float shadow, head and foot hairlines, 32px rows with checkbox, label and drag grip (6px dotted texture, faded when locked), muted note for locked columns.
- **Active filter chips** (`.active`, SCR-TIMELINE, SCR-TIMELINE-EXPORT): wrapped chip row under the filter bar, bold value, `i-x` remove, Clear all as a small quiet button pushed right.
- **Export panel options and preview** (`.opt`, `.pv`, SCR-TIMELINE-EXPORT): 16px control + label grid with muted description, unavailable options muted with a chart-blue reason and warn icon; a 176px live preview of the export paper scaled to 0.42; sticky action bar with a full-width primary.

## Do's and Don'ts

### Do:
- **Do** pair every state colour with its SVG glyph and a word (The Glyph-and-Word Rule).
- **Do** keep amber for actionable elements only, one primary button per view (The Lantern Rule).
- **Do** render record codes in bold mono text-strong, and times, hashes and counts in tabular mono, right-aligned in tables.
- **Do** use dashed lines to mean `proposed` and nothing else in lavender.
- **Do** build depth from ground, panel and inset with 1px hairlines; reserve Float for overlays.
- **Do** draw icons and state glyphs from `assets/symbols.svg`: 1.75-stroke UI icons on 24px, 1.5-stroke plotting marks on 16px.
- **Do** show support as the plain tree; follow Citations until they end in Evidence.
- **Do** use chart blue (`warn`) for caution and incompleteness; keep amber for actions.
- **Do** put a record's mono code on its h1 line.
- **Do** render printable surfaces (report, Timeline export) in the day theme.
- **Do** make destructive actions red: outlined Danger for recoverable ones, filled Purge only for the irreversible hard delete behind typed confirmation (The Red Hand Rule).

### Don't:
- **Don't** show Stance, Review State, Verdict or support state by colour alone.
- **Don't** use amber for decoration, headings or static labels.
- **Don't** draw the support chain as a bearing plot or radial diagram; it was rejected as hard to read and removed from every screen.
- **Don't** put a drop shadow on a resting panel, card, table or callout, and don't nest panels.
- **Don't** put a kicker, eyebrow or id line above or below a page title; the code goes on the h1 line and labels are sentence case.
- **Don't** use Unicode characters as icons; use the SVG symbols.
- **Don't** set `action-day` text on `panel-2-day`; it falls below 4.5:1 (4.32).
- **Don't** use amber for warnings, Restricted Evidence or unsupported state.
- **Don't** colour a destructive action amber, and don't fill a red button for anything short of Purge.
- **Don't** load fonts, icons or scripts from external hosts; everything is self-hosted.
