# Decision: Events carry an actor side, a basis, a confidence and link roles

Status: accepted
Date: 2026-12-07

## Context
A Timeline is read to answer "who did what, to what, when, and how sure are we". An Event today has a title, description, time, precision, kind, Category, links to Observations and Citations. Four things that reading needs are missing:

- **Who acted.** Attacker, responder or someone else. The only signal is a Threat Actor link, and responder actions have none.
- **How we know.** Measured from a log, inferred, assumed or stated by the owner.
- **How sure.** Findings have a Confidence (0 to 100); Events do not.
- **Which way.** An Event links Observations, but cannot say which link is the source and which the target ("203.0.113.77 → app-01").

Analysts fill the gap with Tags. In INC-0002, 24 Events carry `basis:measured`, and others carry `basis:assumed`, `basis:unresolved`, `basis:owner-stated` and `actor-unconfirmed`. ADR 0036 says Tags are annotations, not structure, so these cannot be filtered, exported or reported reliably. The critique of the Timeline (2026-12-07, `.impeccable/critique/`) found these gaps the main reason the Timeline is harder to read than the earlier static incident viewer.

## Decision
- **Actor side** (`actor_side`, enum `ActorSide`): `attacker`, `responder`, `other`, `unknown`; nullable, and null reads as `unknown`.
  - It is part of the Event claim: changing it is an edit, audited with the Event, and it moves `version`.
  - It is independent of Threat Actor links. An Event may be `attacker` with no Threat Actor known, and linking a Threat Actor does not set it.
  - Status Events (ADR 0022) have none.
- **Basis** (`basis`, enum `EventBasis`): `measured` (read from a log or system record), `inferred` (concluded from other measured facts), `assumed`, `owner-stated` (said by the system owner, not checked), `unresolved` (conflicting or unknown); nullable.
  - The Timeline's "Facts only" filter is `basis = measured` with Review State `accepted`.
- **Confidence** (`confidence`, integer 0 to 100, nullable): same meaning and rules as on a Finding. `PATCH confidence: null` clears it.
- **Link roles**: `event_links` gains `role` (enum `EventLinkRole`): `source`, `target`, `involved`; the default is `involved`, so every existing link keeps its meaning.
  - An Event may have several of each role.
  - The API and Import Bundle take `observations` as before (all `involved`), plus optional `sources` and `targets` lists of codes or bundle ids.
  - A code may appear in one role only per Event.
  - Host Merge (`EventLinksParticipant`) keeps each link's role.
- **Filters** (Timeline grammar, `TimelineFilters`): `actor:attacker,responder`, `basis:measured`, `confidence:` comparators and ranges (as on Findings), `source:CODE`, `target:CODE`. The existing `host:` keeps matching any role.
- **Support and review**: the new fields add nothing to Support and follow the existing Event Review State rules: an Agent's new Event starts `proposed`, and an edit, by anyone, leaves the Review State as it is.
- **Imports**:
  - Bundle version `2.2` adds `actor_side`, `basis`, `confidence`, `sources` and `targets` to `EventRecord`; older versions refuse them.
  - The natural key is unchanged, so a matched Event keeps its own values.
  - `BundleBuilder` writes them.
- **Exports**:
  - Timeline CSV and JSON gain the columns.
  - STIX carries them in `x-imladris-event`. Link roles map to `x_imladris_source_refs` / `x_imladris_target_refs`, with no new SDO.
  - The Report prints actor and basis beside each Event statement.
- **Existing Tags**: a one-off, opt-in artisan command `events:fields-from-tags {incident} --as=USER` sets `basis` from `basis:<value>` and `actor_side = unknown` from `actor-unconfirmed` where the field is empty.
  - Each change is a normal audited edit by the named person.
  - The Tags are left in place for the user to remove.
  - No migration rewrites data.

## Consequences
- **Timeline layout:** the agreed design uses these fields: one line per Event, with the actor bar by the Category, source and target columns, Conf., and a "Facts only" toggle.
- **Glossary:** gains Actor side, Basis and Link role.
- **Extra work:** Event Data, requests, filters, the Import schema, three exporters, the CLI (`events add|edit --actor --basis --confidence --source --target`) and the Agent skill change together.
- **Responder work:** responder actions become first-class Timeline rows, rather than being hidden among attacker activity or kept off the Timeline.
- **Basis is self-reported:** a wrong value is caught by review, like any other field.

## Supersedes
None (extends ADR 0036 by moving two common Tag uses into fields)
