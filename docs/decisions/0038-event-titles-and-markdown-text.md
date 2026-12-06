# Decision: Event titles, and markdown in long-text fields

Status: accepted
Date: 2026-12-06

## Context
An Event has one text field, `description`. Analysts write detailed descriptions, so Timeline rows become paragraphs and the Timeline is hard to scan. The narrative Timeline mockup (SCR-TIMELINE-NARRATIVE) already shows a one-line title per Event. Long-text fields across the record model are plain text, while analysts want lists, code spans and links in them.

## Decision
- **Event title**: Events gain `title`, plain text, 1 to 200 characters, required on create through the API and the web form. `description` stays the detailed account, becomes optional (empty allowed), and its limit rises to 20,000 characters.
  - When a title is not given (Import Bundles, older clients) the server derives it from the first non-empty line of the description, with markdown markers removed and cut on a word boundary. The same rule backfills existing Events.
  - The title is not part of the Import natural key, so re-running a parser with better titles still matches.
  - Timeline rows, search hits, graph nodes, Report entries and exports lead with the title. The Timeline column set gains `title`, which replaces `description` in the default columns.
  - Status Events take `Incident status changed from X to Y` as their title.
- **Markdown**: these fields are CommonMark with GitHub extensions (tables, strikethrough, task lists, autolinks): Event `description`, Finding `narrative`, Course of Action, Indicator, Evidence, Relationship, Reference Link and Reference Data `description`, and Incident `summary`. Titles, names and statements stay plain text.
  - The server renders, with `league/commonmark`, in one place (`App\Text\Markdown`). Raw HTML is escaped, unsafe link schemes are dropped, images are not loaded (shown as links), and links get `rel="noopener noreferrer nofollow"`.
  - API Data carry the raw field plus `<field>_html`. The web shows the HTML; PDF exports reuse the renderer; CSV, JSON, STIX, Markdown exports and Import Bundles carry the raw text.
- **Import Bundle 2.1** (additive): Event records take an optional `title`. 1.x and 2.0 are still read. Bundle export writes 2.1. ADR 0036's Tags and Category move to the next additive version, 2.2.

## Consequences
- Timelines scan by title; detail stays one click away.
- Every long-text field shares one renderer and one sanitising policy, so changing it is one edit.
- Derived titles for imported Events are only as good as the first line; parsers emit proper titles.
- Responses grow by the `_html` siblings.

## Supersedes
None (amends the bundle version named in ADR 0036)
