---
name: imladris
description: An incident console where every conclusion shows its Support and the Evidence behind it.
colors:
  accent: "#6d28d9"
  accent-hover: "#5b21b6"
  accent-text: "#5b21b6"
  accent-soft: "#f1ebfb"
  accent-line: "#d8c8f5"
  focus: "#7c3aed"
  accent-on-top: "#a78bfa"
  top: "#2b1d38"
  top-hover: "#3b2a4b"
  top-text: "#f3eef8"
  top-muted: "#c9bdd6"
  bg: "#faf9fc"
  panel: "#ffffff"
  panel-2: "#f6f4f9"
  hover: "#f3f0f8"
  line: "#e4e2ea"
  line-strong: "#cfcad8"
  text: "#1d1726"
  text-2: "#4f475e"
  text-3: "#6a6379"
  ok-bg: "#ecfdf3"
  ok-text: "#067647"
  ok-line: "#abefc6"
  warn-bg: "#fffaeb"
  warn-text: "#93370d"
  warn-line: "#fedf89"
  bad-bg: "#fef3f2"
  bad-text: "#b42318"
  bad-line: "#fecdca"
  info-bg: "#eff8ff"
  info-text: "#175cd3"
  info-line: "#b2ddff"
  neu-bg: "#f2f4f7"
  neu-text: "#344054"
  neu-line: "#d0d5dd"
  danger: "#c4320a"
  danger-hover: "#a3290a"
  tlp-ground: "#000000"
  tlp-red: "#ff2b2b"
  tlp-amber: "#ffc000"
  tlp-green: "#33ff00"
  tlp-clear: "#ffffff"
  dark-bg: "#16111d"
  dark-panel: "#1f1828"
  dark-panel-2: "#251d2f"
  dark-line: "#352c40"
  dark-text: "#efeaf5"
  dark-text-3: "#a59bb3"
  dark-accent: "#7c3aed"
  dark-accent-text: "#c4b5fd"
  dark-top: "#0f0b14"
typography:
  headline:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "24px"
    fontWeight: 600
    lineHeight: "32px"
    letterSpacing: "-0.01em"
  title:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "16px"
    fontWeight: 600
    lineHeight: "24px"
    letterSpacing: "-0.01em"
  subtitle:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "14px"
    fontWeight: 600
    lineHeight: "20px"
  stat:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "20px"
    fontWeight: 600
    fontFeature: "tnum"
  body:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "14px"
    fontWeight: 400
    lineHeight: 1.5
    fontFeature: "cv11, ss01"
  body-sm:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "13px"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "12px"
    fontWeight: 500
    lineHeight: 1
  mono:
    fontFamily: "JetBrains Mono, ui-monospace, Menlo, Consolas, monospace"
    fontSize: "0.93em"
    fontWeight: 400
    fontFeature: "tnum"
rounded:
  xs: "4px"
  sm: "6px"
  md: "8px"
  lg: "12px"
  pill: "999px"
spacing:
  1: "4px"
  2: "8px"
  3: "12px"
  4: "16px"
  5: "20px"
  6: "24px"
  8: "32px"
components:
  button-primary:
    backgroundColor: "{colors.accent}"
    textColor: "#ffffff"
    typography: "{typography.body-sm}"
    rounded: "{rounded.sm}"
    padding: "0 14px"
    height: "34px"
  button-primary-hover:
    backgroundColor: "{colors.accent-hover}"
  button-secondary:
    backgroundColor: "{colors.panel}"
    textColor: "{colors.text}"
    rounded: "{rounded.sm}"
    padding: "0 14px"
    height: "34px"
  button-ghost:
    backgroundColor: "transparent"
    textColor: "{colors.text-2}"
    rounded: "{rounded.sm}"
    height: "34px"
  button-danger-outline:
    backgroundColor: "{colors.panel}"
    textColor: "{colors.bad-text}"
    rounded: "{rounded.sm}"
    height: "34px"
  button-danger:
    backgroundColor: "{colors.danger}"
    textColor: "#ffffff"
    rounded: "{rounded.sm}"
    height: "34px"
  badge-neutral:
    backgroundColor: "{colors.neu-bg}"
    textColor: "{colors.neu-text}"
    typography: "{typography.label}"
    rounded: "{rounded.pill}"
    padding: "0 8px 0 6px"
    height: "22px"
  badge-success:
    backgroundColor: "{colors.ok-bg}"
    textColor: "{colors.ok-text}"
    rounded: "{rounded.pill}"
    height: "22px"
  badge-warning:
    backgroundColor: "{colors.warn-bg}"
    textColor: "{colors.warn-text}"
    rounded: "{rounded.pill}"
    height: "22px"
  badge-danger:
    backgroundColor: "{colors.bad-bg}"
    textColor: "{colors.bad-text}"
    rounded: "{rounded.pill}"
    height: "22px"
  badge-info:
    backgroundColor: "{colors.info-bg}"
    textColor: "{colors.info-text}"
    rounded: "{rounded.pill}"
    height: "22px"
  badge-proposed:
    backgroundColor: "transparent"
    textColor: "{colors.text-2}"
    rounded: "{rounded.pill}"
    height: "22px"
  marking:
    backgroundColor: "{colors.tlp-ground}"
    textColor: "{colors.tlp-amber}"
    rounded: "{rounded.xs}"
    padding: "0 6px"
    height: "20px"
  input:
    backgroundColor: "{colors.panel}"
    textColor: "{colors.text}"
    typography: "{typography.body}"
    rounded: "{rounded.sm}"
    padding: "0 10px"
    height: "36px"
  topbar:
    backgroundColor: "{colors.top}"
    textColor: "{colors.top-text}"
    height: "52px"
    padding: "0 16px"
  sidenav-item-active:
    backgroundColor: "{colors.accent-soft}"
    textColor: "{colors.accent-text}"
    rounded: "{rounded.sm}"
    padding: "7px 10px"
  panel:
    backgroundColor: "{colors.panel}"
    rounded: "{rounded.md}"
    padding: "16px"
  stat:
    backgroundColor: "{colors.panel}"
    typography: "{typography.stat}"
    rounded: "{rounded.md}"
    padding: "12px 16px"
  dialog:
    backgroundColor: "{colors.panel}"
    rounded: "{rounded.lg}"
    width: "560px"
---

# Design System: imladris

Source of truth: `docs/design/mockups/` (shared stylesheet `assets/imladris.css`, icon sprite `assets/icons.svg`, theme toggle `assets/theme.js`, self-hosted fonts in `assets/fonts/`). `scr-finding-supported.html` is the reference shell. Token names below match the CSS custom properties (`--accent`, `--line`, `--ok-bg` and so on).

## Overview

**Creative North Star: "The Incident Console"**

imladris looks like the incident-management SaaS analysts already use (Sentry, PagerDuty, TheHive, Linear): a dark aubergine top bar for global areas, a per-Incident section nav on the left, a page header, a strip of key numbers, then the work in plain bordered tables and panels. Trust comes from explicit Support badges and Citation lists, not from a visual metaphor. The interface is quiet, dense and familiar so the claims, codes and hashes carry the attention.

Light is the default; a full dark theme is switched with `data-theme="dark"` on the root element (persisted in `localStorage` as `imladris-theme`, overridable with `?theme=`). Every token has a dark value; the dark theme is a peer, not an afterthought, because analysts work at night.

**Key Characteristics:**
- Aubergine top bar, white panels on a faintly violet ground, 1px hairline borders, 8px radius.
- One violet accent, reserved for primary actions, links, focus, selection and the current nav item.
- Every state badge carries an icon and a word; colour is never the only signal.
- TLP and PAP markings use the FIRST TLP 2.0 colours on black.
- Inter for UI, JetBrains Mono for codes, hashes and times.

## Colors

A neutral violet-tinted grey scale, one saturated violet accent, and five semantic tones that only appear inside badges and alerts.

### Primary
- **Console Violet** (`accent`): the primary button fill, the active count badge, progress bars and the live dot. In dark it lifts one step (`dark-accent`).
- **Violet Ink** (`accent-text`): links, the current sidenav item's text, the selected tab. In dark it becomes the pale `dark-accent-text` for contrast.
- **Violet Wash** (`accent-soft`, edged by `accent-line`): the current sidenav item, selected table rows, checked choices, set filter chips, the live-update banner and text selection.
- **Focus Violet** (`focus`): the 2px focus outline (offset 2px) and focused input borders, with a 3px `accent-soft` ring.
- **Top-bar Lilac** (`accent-on-top`): the accent as it appears on the aubergine bar only (current-section underline, counts on the bar, search and button focus).

### Secondary
- **Aubergine** (`top`, hover `top-hover`): the top bar and the mockup id tag. Text on it is `top-text`; inactive links are `top-muted`. In dark it deepens to `dark-top`.

### Tertiary (semantic tones)
Each tone is a triple of background, text and border, used together: success (`ok-*`), warning (`warn-*`), danger (`bad-*`), info (`info-*`), neutral (`neu-*`). `danger` and `danger-hover` are the only solid destructive fill.

### Neutral
- **Lavender Paper** (`bg`): the page ground. Dark: `dark-bg`.
- **Panel White** (`panel`): panels, tables, the sidenav, dialogs, inputs. Dark: `dark-panel`.
- **Panel Tint** (`panel-2`): table headers, panel and dialog footers, read-only inputs, code blocks, dropzones. `hover` is the row and menu hover.
- **Hairline** (`line`) and **Firm Line** (`line-strong`): panel and row dividers; button, input and proposed-badge strokes.
- **Ink** (`text`), **Secondary Ink** (`text-2`), **Muted Ink** (`text-3`): headings and body, secondary copy, labels, table headers, meta and codes in titles.

### Marking colours
`tlp-red`, `tlp-amber` (also AMBER+STRICT), `tlp-green` and `tlp-clear` on `tlp-ground`, exactly as FIRST TLP 2.0 specifies. They appear nowhere else.

### Named Rules
**The Violet Means Act Rule.** The accent marks what you can do or where you are: primary actions, links, focus, selection, the current nav item. It never marks a state, a severity or a decoration.

**The Icon And Word Rule.** Support, Review State, Stance, Verdict, Incident Status, Evidence and job status are always a badge with an icon and a word. Colour reinforces; it never carries the meaning alone.

**The Tone Triple Rule.** A semantic tone is always used as its background, text and border together, inside a badge or alert. Semantic colours never colour body text, icons in the nav, or panels.

## Typography

**Body Font:** Inter (self-hosted variable, 100 to 900), fallback `system-ui, -apple-system, "Segoe UI", sans-serif`, with `cv11` and `ss01` on.
**Mono Font:** JetBrains Mono (self-hosted variable), fallback `ui-monospace, Menlo, Consolas, monospace`, tabular figures.

**Character:** a single workhorse sans at product sizes, with a mono for anything an analyst might copy, compare or sort.

### Hierarchy
- **Headline** (`headline`): the page title `h1`. Record codes sit inside it as a muted mono prefix at 0.8em.
- **Title** (`title`): section titles and dialog titles.
- **Subtitle** (`subtitle`): panel heads and `h3`.
- **Stat** (`stat`): the value in a key-numbers tile.
- **Body** (`body`, 14px): default text; long prose caps at 72ch.
- **Body small** (`body-sm`, 13px): tables, nav, buttons, definition lists, alerts.
- **Label** (`label`, 12px, 500): table headers, stat labels, badges, hints. Sentence case.
- **Mono** (`mono`, 0.93em): codes (`FD-007`, `EV-012`), SHA-256 hashes (break anywhere), times, markings, `kbd`.

### Named Rules
**The Copyable Is Mono Rule.** Codes, hashes, times and markings are always JetBrains Mono with tabular figures; nothing else is.

**The Sentence Case Rule.** Labels, headers, buttons and nav are sentence case at normal tracking. No uppercase labels.

## Layout

The shell is a CSS grid: a sticky 52px top bar across the top; a sticky 232px Incident sidenav on the left (Incident switcher with code, title and status, then sections with icons and count badges); main content padded 24px by 32px. Global screens (Incidents, Reference Data, Admin) drop the sidenav.

Every screen opens the same way: breadcrumbs where the Breadcrumb Rule asks for them, then a page header with the title (code inside the `h1`), a meta row (separated by small dots) with markings and Author, and one primary button top right beside secondary ones. List screens follow with a key-numbers strip (tiles of at least 150px, auto-fit, 12px gap), a toolbar (search, segmented filter with counts, dashed filter chips) and a bordered table. Record screens split main into content plus a 340px sticky Details aside (definition lists, markings, Author, history).

**The Record View Rule.** Every record view (Observation, Evidence, Finding, Action, Indicator) is `components/ui/RecordView.vue`: breadcrumb, then the page header across the full width with its actions top right, then content beside the Details aside. Facts about the record (states, dates, owner, confidence, markings, Author, version) go in the aside; the content column holds what the record says (statement, narrative, description, rule) and its related tables. A long title (a Finding statement) is clamped to two lines with the full text in its `title`, and repeated whole as the first paragraph. Sections with no rows do not take a table each: they are named together in one "None yet: ..." line. In Citation tables an excerpt is clamped to three lines with Show, and a SHA-256 is eight characters plus a copy button; nothing scrolls sideways at 1440px.

**The Breadcrumb Rule.** A record view or a sub-page (a form, an export, an admin page under Settings) gets a breadcrumb whose first crumb links back to its list or parent page, and whose last crumb is the record's code or the page's name. Top-level pages (the lists, the one-page sections, Settings itself) have none. The list crumb restores the remembered list URL where the list remembers one (`lib/listMemory.ts`); there is no separate "All <section>" link.

**The List and View Rule.** Every section that holds records of its own has two pages: a list at `/incidents/{code}/<section>` and a view page per record at `/incidents/{code}/<section>/{CODE}` (Observations, Evidence, Findings, Actions, Indicators, Imports). The list never shows a record's detail and the view page never shows the list. List filters live in the query string (`?status=`, `?filter=`), so a link or the back button restores them; the list remembers its URL and scroll position (`lib/listMemory.ts`) and the view page's list breadcrumb returns to that URL. Sections that are one page by nature (Overview, Review queue, Timeline, Members, Status, Markings, Exports) are exempt.

**The Form Rule.** Required fields show; every optional field sits behind one `components/ui/MoreFields.vue` disclosure ("More fields, N optional"), open when any of them holds a value or has an error. Markings on a new record show as the inherited group; pickers appear only behind "Change markings". Times are typed and shown as UTC ISO text (`2026-12-03 07:30`, label "(UTC)", `lib/format.ts` `parseUtc`), dates as `2026-12-03`; never `datetime-local` or `date` inputs, which show the browser's zone and locale.

Tables: 12px header labels on `panel-2`, 13px cells, hairline row dividers, hover row tint, numbers and times right-aligned with tabular figures, a footer with counts and paging.

Spacing steps are 4, 8, 12, 16, 20, 24, 32px; 16px is the default gap between blocks, 20px under the page header and stats strip, 28px above section titles.

Responsive: below 1100px the Details aside stacks under the content; below 860px the sidenav becomes a wrapped row of bordered pills above main, top-bar nav hides, the search grows, forms and grids go single column. Print hides the top bar, sidenav and actions.

## Elevation & Depth

Flat by default: depth comes from the ground, panel and hairline borders. Shadows are limited to two tokens.

### Shadow Vocabulary
- **Rest** (`--shadow-sm`: `0 1px 2px rgba(29, 23, 38, .06)`): buttons, inputs and the pressed segment of a segmented control.
- **Pop** (`--shadow-pop`: `0 4px 6px -2px rgba(29, 23, 38, .06), 0 12px 24px -4px rgba(29, 23, 38, .14)`): dialogs, menus and toasts only. Dark uses stronger black values.

Dialogs sit on a scrim (`rgba(29, 23, 38, .45)`, dark `rgba(0, 0, 0, .6)`).

### Named Rules
**The Only Floating Things Rule.** Pop shadow belongs to what floats over the page (dialog, menu, toast). Panels, tables and tiles never cast one.

## Shapes

Gently rounded and consistent: 8px for panels, tables, tiles, alerts, choices and the Incident switcher; 6px for buttons, inputs, nav items and search; 4px for markings, `kbd` and square stance badges; 12px for dialogs and mockup state frames; full pills for badges, counts and avatars (Agents get a 6px rounded square avatar with the agent icon, people a circle with initials). Borders are 1px solid; dashed means provisional (Proposed badges, unset filter chips, dropzones, proposed links in a Support tree).

Icons come from one sprite, `assets/icons.svg`: 24px grid, 1.75 stroke, round caps and joins, `currentColor`, drawn at 16px (14px small, 20px large, 13px inside badges).

## Components

### Buttons
- **Shape:** 34px tall, 6px radius, 13px medium label, optional 16px leading icon (28px tall small variant; square icon-only variants).
- **Primary:** Console Violet fill, white text; one per page header.
- **Secondary:** panel fill, firm-line border, rest shadow; hover to `hover`.
- **Ghost:** no border or shadow, `text-2`; for toolbars and row actions.
- **Danger outline:** danger-tone text and border; for Reject, Roll back, Lift restriction, Loosen markings.
- **Danger solid:** `danger` fill; only for Purge.
- **Loading:** label hidden, white spinner. **Disabled:** 50% opacity, no shadow.

### Badges
- **Shape:** 22px pill, 12px medium, 13px icon then word.
- **Mappings:**
  - Support: Supported (success, `s-supported`), Unsupported (warning, `s-unsupported`), Refuted (danger, `s-refuted`), Cycle (warning, `s-cycle`).
  - Review State: Accepted (success, `s-accepted`), Proposed (dashed, `s-proposed`), Rejected (danger, `s-rejected`).
  - Stance, as square badges: Supports (success, `st-supports`), Refutes (danger, `st-refutes`).
  - Verdict: Malicious (danger, `v-malicious`), Suspicious (warning, `v-suspicious`).
  - Incident Status: Open (danger, `alert-octagon`), Contained (warning, `shield`), Closed (neutral, `archive`).
  - Evidence: Registered (success, `fingerprint`), Restricted (info, `lock`), Failed (danger).
  - Jobs: Queued (neutral, `clock`), Running (info, `loader`), Succeeded (success, `check`), Rolled back (neutral, `undo`).
- **Plain** (transparent, firm border) for kinds and flags such as "Lead only"; **accent** for roles and the current user.

### Markings
Mono 11px semibold, 20px tall, 4px radius, always the full word (`TLP:AMBER`, `PAP:GREEN`). An override set on the record is solid: black ground, FIRST colour text. An inherited marking is outlined: transparent, muted text, firm-line inset ring, with a title naming its source ("Inherited from INC-0031"). TLP and PAP sit together in a 4px-gap group in page meta, Details asides and table cells. Exception: the Timeline narrative view (`SCR-TIMELINE-NARRATIVE`) leaves out a marking that only inherits the Incident default, and a note above the list says so; overrides and every Table view cell still show it.

### Navigation
- **Top bar:** wordmark (violet rounded-square mark plus "imladris"), Incidents, Review queue with count, Reference Data, Admin; current section underlined in lilac; search with `kbd` hint; theme toggle; user with role.
- **Sidenav:** Incident switcher card, then 13px items with muted icons and right-aligned counts; current item in Violet Wash with violet icon and text.
- **Tabs:** 13px, current tab violet with a 2px violet underline.

### Panels, tiles and tables
- **Panel:** white, hairline border, 8px radius; head (12px by 16px, bottom rule), body 16px, optional tinted footer with right-aligned buttons.
- **Stat tile:** muted 12px label with icon, 20px semibold value, optional note; linked tiles take an accent-line border on hover.
- **Definition list:** 104px muted term column, 10px by 12px gaps, 13px.
- **List rows:** one line where the record allows it (name, then a muted truncated detail, Tags at the end; `td.line` with `.cell-line`). Rows show coloured Tags only, two then +N (`RowTags`); the record view shows them all. A list hides its Markings column when no row on the page has its own marking.

### Inputs / Fields
36px, 6px radius, firm-line border, rest shadow; focus swaps the border to Focus Violet with a 3px Violet Wash ring; invalid uses the danger text colour for border and message. Labels 13px medium above, hints and errors 12px below; "(optional)" in muted weight. Selects use a drawn chevron. Choice cards (radio or checkbox) are bordered tiles that turn Violet Wash when checked.

### Filter bar
Every list but the Timeline filters through `components/filters/FilterBar.vue`, in this order: the grammar input (search icon, `field:value`, field and value autocomplete in a listbox under it), the segmented control where the list has a status (it sets that one grammar field), a dashed "More" chip (values of the list's enumerable fields, one click adds or removes the term) and a ghost "?" (every field the list's registry knows, with its values or an example). Applied terms sit on the row below as solid mono filter chips with a remove button and "Clear filters"; free text stays in the input. A bad filter shows the server's message in danger text under it. Field names and values come from the server registry (`GET /api/incidents/{code}/filters/fields?list=`), never a copy in the client.

### Keyboard
One helper, `lib/shortcuts.ts`. Every page: `/` focuses the list's filter bar (the top search where there is none), `?` opens the "Keyboard shortcuts" dialog listing the current page's keys. Lists (Observations, Evidence, Findings, Indicators, Actions, Records, Imports, Review queue) use `useListShortcuts()`: `j`/`k` move the active row (2px Focus Violet outline inset on the row, `aria-current="true"`, scrolled into view), `Enter` opens it, `x` toggles its checkbox where the list selects. The Review queue adds `a` (accept the active claim) and `r` (open it and focus the reason, which rejecting requires; `r` never rejects). The Timeline keeps `Enter` on a focused row, and `j`/`k`/`Esc` while an Event is open. Keys never fire while typing in a field or under an open dialog, nor with Ctrl, Meta or Alt held. Show keys as `kbd`.

### Markdown
Long-text fields (ADR 0038) show the server's sanitised HTML in `Markdown.vue` (`.prose.md`): body 14px, 72ch cap, headings all at body or body-small size so they never outrank the page's own `h1` to `h3`, lists indented 24px, inline `code` on Panel Tint, `pre` blocks as the mono 12px code block, tables in the 13px hairline style, blockquotes with a firm-line rule, task-list checkboxes disabled, links in Violet Ink. Table cells clamp it to three lines; list cells that excerpt a description show plain text. Editing uses `MarkdownField.vue`: the textarea under a Write | Preview tab pair (Tabs pattern, arrow keys) with the hint "Markdown supported" right-aligned on the tab rule; Preview shows a loading line, an error with Retry, or the rendered result.

### Feedback
- **Alerts:** a tone triple box with icon, bold lead sentence, 13px text. Alerts are for state (failure, stale, closed, queued); page guidance is an explainer.
- **Explainers:** `Explainer.vue`, one info-tone line of at most one sentence (no bold lead) with a ghost "Dismiss this note" button; the dismissal is kept per explainer id in localStorage (`imladris:explainer:<id>`). Never put a rule the user must act on in one; at most one per page.
- **Glossary terms:** `Term.vue` makes a term in a heading, legend or Details `dt` a button with a dotted underline that opens its definition in a 320px pop-shadow note (Escape or an outside press closes it, focus stays on the term). The wording is `lib/glossary.ts`, which `glossary.test.ts` holds equal to GLOSSARY.md; add a term there first. Use it once per term per page, never in table headers (the table scroller clips it) or running text.
- **Live-update banner:** Violet Wash with a pulsing violet dot (static under reduced motion), names what changed and offers to refresh.
- **Toasts:** bottom right, 380px, pop shadow.
- **Feeds** (custody, activity): 23px round icon nodes on a hairline spine, mono times.
- **Support tree:** nested list with hairline guides; proposed nodes get a dashed underline on the code.
- **Compare grid** (409 conflicts, merges): field, theirs, yours; changed rows in the warning wash, `del` in danger and `ins` in success text.
- **Empty states:** centred 28px muted icon, title, 48ch explanation.

### Mockup conventions
Static mockups only: a dialog or menu that would open on interaction is drawn open inside a `.state` frame (dashed firm border, 12px radius, tinted ground, a "State:" label) below the page. Each page carries a `.mock-id` tag (aubergine, mono 11px) naming its screen id. Neither ships in the app.

## Do's and Don'ts

### Do:
- **Do** put the record code inside the page `h1` and give each page header exactly one primary violet button.
- **Do** pair every state with its icon and word from the mappings above; use the dashed badge for Proposed.
- **Do** show markings as FIRST TLP 2.0 badges, outlined when inherited and solid when overridden.
- **Do** right-align numbers and times in tables with tabular figures, and set codes, hashes and times in JetBrains Mono.
- **Do** define every new colour as a light token with a `[data-theme="dark"]` value.
- **Do** load only the self-hosted Inter and JetBrains Mono files and the `assets/icons.svg` sprite.

### Don't:
- **Don't** use the violet accent for a state, severity, chart series or decoration.
- **Don't** fill a button red except Purge; every other destructive action is the red outline.
- **Don't** convey Support, Review State, Stance, Verdict or markings by colour alone.
- **Don't** put shadows on panels, tables or tiles; pop shadow is for dialogs, menus and toasts.
- **Don't** add uppercase eyebrow labels or kickers above titles.
- **Don't** load fonts, icons or scripts from a CDN.
