# Record types

What each record is, what it cites, and what the server refuses. Flags: `imladris <group> <command> --help`.

## Evidence (`EV-001`)

An immutable item (file, log extract, command output, screenshot, written observation) identified by its SHA-256 and provenance. `evidence add` hashes locally and the server confirms the hash. Only registered Evidence can be cited; `pending` and `failed` never can. Never edited: `--supersedes EV-001` replaces an item, `evidence redact` makes a new item with sensitive content removed. Every download is an `accessed` entry in its Chain of Custody (`evidence custody`). `evidence cited-by` lists the claims resting on it.

## Observations (`HO-`, `IP-`, `DN-`, `NW-`, `SV-`, `FI-`, `UA-`, `ID-`, `TA-`, `EX-`, `MX-`, `XC-`, `RK-`, `UR-`, `NT-`, `EA-`, `EM-`, `PR-`, `SW-`)

What was seen in this Incident; may be wrong. `observations add CODE KIND VALUE`; the kind names for `add` (`ip`, `domain`, `user-account`, `x509-certificate`, `registry-key`, `url`, `network-traffic`, `email-address`, `email-message`, `process`) differ from those for `list --kind` (`ip_address`, `domain_name`, `user_account`, `x509_certificate`, `registry_key`, `url`, `network_traffic`, `email_address`, `email_message`, `process`).

- A Service or File belongs to a Host (`--host HO-001`), and a Mutex may (`mutex`: VALUE is its case-sensitive name); a Service's VALUE is `port/protocol` (`445/tcp`). A certificate's VALUE is its SHA-256 fingerprint. A Registry Key needs `--host`; its VALUE is the key path (hive aliases like HKLM are expanded), with `--value-name`, `--value-data`, `--data-type`; a value that changes later is an Event, not a new row. Network Traffic is one connection or flow: VALUE is the destination (an IP Address or Domain Name code), with `--src` (same), `--protocol` (repeatable, lower case, outermost first: `--protocol ipv4 --protocol tcp`), `--start` (required, ISO 8601 with offset), `--end`, `--src-port`, `--dst-port`, `--bytes-out`, `--bytes-in`, `--packets`. Its natural key is src, dst, dst port, protocols and start, so the same flow is recorded once; `observations edit` takes `--dst`. Create the IP Addresses first.
- A URL's VALUE is the absolute URL; scheme and host are lower-cased, the default port, trailing dot and fragment dropped, path and query kept as written. Its Domain Name or IP Address (`attributes.domain`) is found from its host on read when that Observation exists, never stored.
- An Email Address's VALUE is the address (lower-cased; at most 254 characters), with optional `display_name`. An Email Message points at other Observations: `from`, `sender`, `to`, `cc`, `bcc` (Email Address codes) and `attachments` (File codes), plus `message_id`, `subject`, `date` (with offset) and `received_lines`. It needs a `from` or a `message_id`; the message id (brackets stripped, case ignored) is its natural key. Who owns, impersonates or uses an address is a Relationship, not an attribute.
- A Process needs `--host`; its VALUE is the command line. Typed references by code: `--image` (a File), `--user` (a User Account), `--parent` (a Process); also `--pid`, `--process-guid`, `--created-time` (with an offset), `--cwd`, `--integrity-level` (untrusted, low, medium, high, system). PIDs are recycled, so a Process needs `--process-guid` or `--created-time` (the server refuses one with neither); its identity is the Host plus the GUID when given, else the Host, PID and start time (or image, command line and start time without a PID). A repeat of the same process (another action, a later sighting) is an Event, not a new row.
- An IP Address is never a property of a Host: join them with a time-bound Relationship.
- An Exposure's VALUE is the Host or Service code it affects, with `--cve` (a Vulnerability in Reference Data) or `--weakness`, and `--status` suspected, confirmed, exploited or remediated.
- Software is a product at one version, not an installation: VALUE is its name, with `--vendor`, `--product-version`, `--cpe` (CPE 2.3, validated) and `--swid`, `--language` (repeatable). Its key is the CPE when given, else vendor, name and version. It has no `--host`.
- A natural key is unique per Incident: an existing one is refused, so search first. Duplicates are resolved by a person's Merge (`observations merge`, reversible with `unmerge`).
- `observations cite` backs the Observation itself (the Evidence an Exposure rests on).

### Filtering Observations (`observations list --filter TEXT`)

The CLI sends TEXT unparsed as the `filter` query parameter; the server parses it. The web search box, its chips and the URL (`?filter=`) use the same grammar. `--limit` and `--offset` page the result (the total is in the `X-Total-Count` header).

- Terms are separated by whitespace and all must match. A bare word or a `"quoted phrase"` is text: a substring of code, name or natural key.
- `field:value` matches; `-field:value` negates. Quote values with spaces: `author:"jane smith"`.
- Comparators: `>=`, `<=`, `>`, `<` (`tlp:>=amber`). Date ranges: `a..b` (`created:2026-01-01..2026-02-01`).
- Fields: `kind`; `state` (review state); `author` (username, `agent` for any Agent, `agent:<slug>` for one named Agent); `import` (`import:IM-003`); `tlp` and `pap` (effective value: `tlp:amber`, `tlp:<=green`); `created` and `updated` (`2026-01-01`, `>=2026-01-01`, range); `cited` (`yes` or `no`); `tag:NAME` (a Tag, system or local) and `highlighted:yes|no` (any coloured Tag, see Highlight).
- Observation fields: `kind:host,ip_address` (comma list is OR); `attr:NAME=VALUE` (equals) or `attr:NAME~VALUE` (contains, case-insensitive) on any details field; `ip:10.0.0.0/8` (IPv4 or IPv6 CIDR); `verdict:malicious|suspicious|benign|unknown|none`; `related:HO-001` or `related:HO-001/uses` (Relationship type); `on:HO-003` (Services, Files and so on on that Host); `seen:2026-01-01`, `seen:>=DAY`, `seen:A..B` (UTC days, Clock Skew applied); `merged:include|only|no` (default `no`). Exposures: `cve:CVE-2024-1234`, `cvss:>=7`, `kev:yes|no`.
- An unknown field or a bad value is a 422 naming the field (`filter`); the CLI prints the message and exits non-zero. Later fields (category) plug into the same grammar.

Example: `observations list INC-0001 --filter 'kind:ip_address -state:rejected cited:no author:agent created:>=2026-01-01 "10.0."'`

### All records (`records list INC-0001 [--filter TEXT] [--limit N] [--offset N]`)

One list over every record type (Events, Observations, Findings, Indicators, Actions, Relationships, Verdicts, Reference Links, Evidence, Clock Skews), newest first; `--limit` defaults to 50 (1-500) and the total is in `X-Total-Count`. Each row has `type`, `code`, `title`, `review_state` (null for Evidence), effective `tlp` and `pap`, `tags` and a `path`. Same grammar as above, with: `type:finding,indicator` (comma list is OR; `event`, `observation`, `finding`, `indicator`, `course_of_action`, `relationship`, `verdict`, `reference_link`, `evidence`, `clock_skew`); `review` or `state`; `author`; `import` (records the Import created); `tlp`; `pap`; `created`; `updated`; `tag:NAME`; `highlighted:yes|no`. Bare words match code and title. Restricted Evidence the reader is not named on shows its code only (null title, no tags, never matched by title or tag). Merged-away Observations and withdrawn records are not listed.

Example: `records list INC-0001 --filter 'type:finding,event -tag:legal-hold highlighted:yes review:accepted'`

`search` also returns `indicator` and `action` hits (code, name, pattern) and `tag` hits (a record carrying a Tag whose name contains the query; the title ends with `[tag: NAME]`).

### Saved filters (`filters`, `--saved`)

Every list (timeline, observations, findings, evidence, indicators, actions, relationships, verdicts, review, records) can keep named filters per Incident, shared with the team.

- `filters list INC-0001 --list observations`
- `filters save INC-0001 "Hot hosts" --list observations --filter 'kind:host -state:rejected' [--columns a,b]` creates, or replaces the one of that name. For `--list timeline` give the structured options of `timeline show` (`--host`, `--review-state`, ...) instead of `--filter`.
- `filters delete INC-0001 "Hot hosts" --list observations [--version N]`
- Any list command takes `--saved NAME` in place of `--filter` (not both). On `timeline show` and `timeline export`, `--saved` replaces the old `--filter` and starts from a saved filter.

## Relationships (`RL-001`)

A typed, directed link between two Observations (`DN-001 resolves-to IP-002`). `relationships types` lists the vocabulary and the kinds each type joins; a type outside it, or a wrong pair of kinds, is refused. `--from`/`--to` bound it in time. `duplicate-of` is made only by Merge.

## Verdicts (`VD-001`)

`malicious`, `suspicious`, `benign` or `unknown` about one Observation. Needs at least one supporting Citation (`--cite EV-001:line 42`), and the last supporting one cannot be withdrawn.

## Events (`EVT-001`)

Something that happened at a time or span. `events add INC-0001 TIME --title "One line, plain text"` (required, 1 to 200 characters; Timeline rows lead with it); `--description` is optional markdown detail (up to 20000 characters; `--description @notes.md` reads it from a file); `edit` takes `--title` and `--description`. Record the time as the source gave it, with a timezone; `--precision` second, minute, hour or day; `--original` keeps the raw string and `--zone` its zone. Link what it involves with `--observation`, `--threat-actor`, `--attack-pattern`, `--software` (Malware or Tool by REF- code or ATT&CK software id such as `S0154`; each repeatable; on `edit` a given list replaces the old one). An Event without Citations is flagged on the Timeline. Status-change Events (written when a Lead changes Incident Status) cannot be cited or edited. Deleting an Event a Finding cites is refused.

## Tags

Names that group records; tagging never changes the record or its `version`. Taggable: Events, Observations, Findings, Indicators, Courses of Action, Relationships, Verdicts, Reference Links, Evidence, Clock Skews (not Reference Data items). Names are lower case `a-z0-9:-`, 1 to 50 characters. `tags apply INC-0001 CODE NAME [--colour C]` (the code prefix picks the type: `EVT-`, `FD-`, `IN-`, `CA-`, `RL-`, `VD-`, `LK-`, `EV-`, `CS-`, anything else an Observation), `tags untag INC-0001 CODE NAME`, `tags list INC-0001`. Bulk (max 500 records): `tags add NAME --incident INC-0001 (CODE... | --filter "kind:host") [--colour C] [--type SEGMENT]`, `tags remove NAME ...` (codes must be one type; `--filter` is Observations only) and `categories set CATEGORY|--clear --incident INC-0001 (--code CODE... | --filter F)`; each prints `N matched, N changed, N skipped`. Manage Tags with `tags create NAME (--incident CODE | --system) [--colour C] [--exportable]`, `tags rename NAME NEW (--incident|--system) --version N`, `tags recolour NAME COLOUR|none ... --version N`, `tags exportable NAME on|off --system --version N`, `tags delete NAME --incident CODE --version N [--yes]` (prints how many records carry it and asks first; without `--yes` it aborts when not interactive); `tags list` with no code lists system-wide Tags (Admin). The colour (red, orange, amber, green, teal, blue, purple, pink) counts only when the tag is new. `add` (and `set` for `clock-skew`, `redact` for evidence) on every taggable type, and `edit` on events, observations, findings, indicators and actions, take repeatable `--tag NAME` (plus `--tag-colour`), applied after the save succeeds; on `edit` it only adds (a lone `--tag` skips the PATCH). Applying is idempotent, so a rerun converges. `show` prints a Tags line (clock-skew prints `tagged ...`).

## Categories

A closed list an Event or Observation may be filed under (one per record, unlike Tags). `categories list [--subject event|observation] [--kind KIND] [--include-retired]` shows the names; retired ones are hidden unless asked for. `events add|edit` and `observations add|edit` take `--category NAME`; `edit` also takes `--no-category` to clear it (not together). An unknown name is refused; a record may keep a retired Category, and `show` marks it `(retired)`. Unlike Tags, a Category is part of the record: changing it raises `version`, so `edit` needs `--version`.

## Courses of Action (`CA-001`)

What responders did or plan to do (`actions add INC-0001 "Isolate fs-01" --remediates HO-001`). `--status` planned (default), in_progress, done or abandoned; `--owner` is an Incident member's username, `--due` a date. `--mitigates` takes an Exposure, Vulnerability or Attack Pattern; `--remediates` a Host, User Account, Exposure or Vulnerability (both repeatable; on `edit` a given list replaces all targets). `actions done CODE CA-001 --version N [--at TIME]` marks it done; a done action without a Citation of Evidence for the act is shown Unsupported and stays out of the Report, so `--cite EV-001` it (`actions cite`, `actions uncite --version`). Planned, in-progress and abandoned actions need no Evidence. Status is progress, not Review State: an Agent that sets `done` leaves the action `proposed`. `actions list --status planned --owner ann` shows overdue ones; `--filter 'status:done -owner:none tag:x text'` takes the shared grammar (status, owner, state, author, tag, category, highlighted). Deleting an action a Finding cites is refused.

## Indicators (`IN-001`)

Detection content built on what the Incident found, not an IOC list (an IP that is bad stays a Verdict). `indicators add INC-0001 "C2 address" "[ipv4-addr:value = '203.0.113.9']" --based-on IP-001 --indicates T1566 --cite EV-001`. `--pattern-type` stix (default, parsed and stored in canonical form; a syntax error answers 422 with the column), pcre (compiled to check it), or sigma, yara, snort, suricata (stored as given, 64 KiB; `@rule.yml` reads the pattern from a file). The pattern and type never change; `edit --version N` changes the rest, a new rule is a new Indicator, and one live Indicator exists per type and canonical pattern. `--based-on` takes Observation codes; `--indicates` a Threat Actor Observation or an Attack Pattern, Intrusion Set, Malware or Tool code (repeatable; on `edit` a given list replaces all links). `--type` (STIX indicator-type, repeatable), `--phase` (ATT&CK tactic such as `command-and-control`, repeatable), `--valid-from`, `--valid-until` (after it the Indicator shows `expired` but is still exported). Like a Verdict it needs Support: cite Evidence (`indicators cite`, `indicators uncite --version`) or let a Finding rest on it; without, it stays out of STIX exports and the Report appendix. It is also left out of an export when a `--based-on` Observation is above the Export Ceiling. Agents' Indicators start `proposed`. `indicators list --valid current|expired --pattern-type stix` or `--filter 'valid:current -pattern_type:sigma tag:x text'` (pattern_type, valid, state, author, tag, category, highlighted); deleting one a Finding cites is refused. In a bundle: record type `indicator` with `based_on` and `indicates` lists (bundle ids or codes).

## Clock Skew (`CS-001`)

Seconds to add to every time a Host recorded, one per Host, citing the Evidence that shows the drift. `clock-skew set` replaces the earlier one; an Agent may not replace an accepted one. Only an accepted Clock Skew shifts the Timeline, and the raw time is always kept.

## Findings (`FD-001`)

One stated conclusion (statement up to 300 characters, optional narrative and Confidence). Cites Evidence, Relationships, Verdicts, Reference Links, Events or other Findings (`findings cite CODE FD-001 RL-003`). `findings add --cite` gives every Citation the same `--locator` and `--excerpt`; to give each its own, add the Finding with one, then `findings cite` the rest one at a time. `findings show` prints the support chain; `findings list --support unsupported` finds the weak ones. A proposed claim it cites is shown but does not count until accepted; a rejected one breaks its Support. Deleting a Finding another Finding cites is refused.

## Reference Data and Reference Links (`REF-...`, `LK-001`)

Reference Data (Threat Actors, Intrusion Sets, Attack Patterns, Malware, Tools, Vulnerabilities) is shared by every Incident; find items with `reference-data list` and `show` (an ATT&CK id such as `T1110.003` or a CVE id works as a code). Agents only read it; Analysts propose changes, Leads and Admins make them. A Reference Link is this Incident's claim about it: a Threat Actor, Event or Finding `uses` an Attack Pattern, a Threat Actor, Event or Finding `targets` a Vulnerability (CVE id), or a Threat Actor is `attributed-to` an Intrusion Set. `uses` may also target Malware or a Tool, and a File Observation is `sample-of` Malware or a Tool (`reference-links add INC-0001 FI-001 sample-of S0154`). Add Malware and Tools with `reference-data add malware|tool NAME` (`--external-id S0154`, `--alias`, `--platform`, `--malware-type` or `--tool-type`, `--single-sample` for one sample rather than a family); a family ATT&CK lacks needs a Lead or Admin before you can link to it, so `propose add` it. It is a claim like any other: cite it. Vulnerabilities come from the NVD Mirror, imported only when something names a CVE (an Exposure, a Reference Link, a bundle), so naming a CVE just works; a Rejected or unknown id is a 422 on that field. `reference-data import nvd --cve CVE-2024-1234 [--cve ...]` imports ahead of need (Leads and Admins). `reference-data nvd status` shows the Mirror (feeds, CVE count, last run, items created and updated); `reference-data nvd refresh` (Leads and Admins) updates it and waits for the run (`--no-wait`, `--timeout`). `reference-data import FILE` still loads a STIX bundle. Filter Vulnerabilities with `reference-data list vulnerability --cvss-min 7 --cvss-max 10 --kev|--no-kev --vuln-status Analyzed`.

## Confidence

`none`, `low`, `med`, `high`, or 0-100, on Findings, Relationships, Verdicts, Reference Links and Exposures: how strongly the Author believes the claim, not how well it is supported. Support is computed; Confidence is stated.
