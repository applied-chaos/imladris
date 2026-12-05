# Decision: STIX export derives sightings from Verdicts and linked Events, and emits observed-data for every Event

Status: accepted
Date: 2026-12-05

## Context
ADR 0024 exports Events only as `x-imladris-event`, a custom object that standard STIX consumers (OpenCTI, MISP, most TAXII clients) ignore, so they receive observables and indicators without the timeline that shows when anything was seen. They also receive no `sighting`, the STIX way to say "this indicator was seen here, between these times, N times", which is what a sharing partner checks first.

imladris already holds the facts: an accepted Malicious Verdict becomes an `indicator` (ADR 0006, 0021), and accepted Events link to the Observations they involve, with Clock Skew applied on read. ADR 0006 rules out an Indicator table; a stored Sighting record would likewise duplicate what Verdicts and Event links say (#83).

## Decision
- **Sightings are derived at export, never stored**: no record, no Review State, no Citations of their own. They are only as strong as the indicator and the Events they count, which carry those.
- **Which**: one `sighting` per exported `indicator` in an Incident export, when the Observations whose Malicious Verdicts produced it have at least one linked Event in the export. Suspicious Verdicts get none, although #83 asks for them: `sighting_of_ref` must name an SDO, and only Malicious Verdicts become indicators (ADR 0006, 0021). The Timeline export has no indicators and so no sightings.
- **Counted Events**: accepted, not status Events, within the Export Ceiling, linked directly to one of those Observations; exactly the Events that leave as `x-imladris-event`. Events above the ceiling do not count and are not hinted at.
- **Properties**: `sighting_of_ref` the indicator; `where_sighted_refs` the organisation identity only (STIX allows only `identity` or `location`; never a Host or a person, whatever `name_individuals` says); `first_seen` the earliest skew-applied Event start, `last_seen` the latest skew-applied end (start when there is none); `count` the number of counted Events; `observed_data_refs` their `observed-data` objects; `created_by_ref` the organisation; `summary` absent (false: the data is our own, not aggregated from other sightings). No `x-imladris-claim` extension, because it is not a claim.
- **Markings**: the strictest TLP among the indicator's Verdict and the counted Events, since the sighting reveals their times. All are within the ceiling by construction.
- **observed-data always on**: every exported Event with at least one exported linked observable also leaves as an `observed-data` SDO, in Incident and Timeline exports alike. There is no export option. Reasons: interoperability is the purpose of the STIX export, and without it a standard consumer loses the timeline entirely; a flag would have to be stored on every export row and offered in the API, page and CLI to keep exports reproducible, doubling the test matrix for a choice nobody needs to make per export; and volume is already bounded, because Events are deliberate claims, not raw telemetry (ADR 0029).
- **observed-data properties**: `first_observed` the skew-applied time; `last_observed` the skew-applied end, else the end of the Event's precision window (a `day` Event at 00:00 covers the day), else the time; `number_observed` 1; `object_refs` the same observables as the Event's `observable_refs` (a Service's Host, as today). An Event with no exported observable gets none, since STIX requires `object_refs`. Author and markings are the Event's. No claim extension: the claim, Review State and Citations stay on `x-imladris-event`, which gains `observed_data_ref` (the `x-imladris-event` extension definition gets a new `version` and `modified`).
- **Ids and determinism**: `observed-data` is `Ids::own('observed-data', event id)`; `sighting` is `Ids::own('sighting', incident id + indicator id)`, because indicator ids come from the pattern alone and repeat across Incidents. `created`/`modified` come from record history: observed-data takes the Event's; a sighting's `created` is the earliest `created_at` of its Verdicts and `modified` the latest `updated_at` among those Verdicts and the counted Events. Unchanged data re-exports byte for byte (ADR 0021).
- **Amends ADR 0024**: Events are `x-imladris-event` plus `observed-data`; the mapping gains sightings. All other rules there stand.

## Consequences
- Standard consumers get when and how often each IOC was seen, and the timeline as observed-data, without reading our extensions.
- An Event linked to several observables appears once as observed-data, not once per observable; a consumer counting observed-data per observable sees Events, not detections.
- A sighting changes whenever an Event is accepted, rejected, linked or moved above the ceiling; `modified` follows, so consumers update it in place.
- Bundles grow by one object per Event that has exported observables, and one per sighted indicator.
- Suspicious activity is shared only as the `x-imladris-verdict` extension; sighting it would need a non-indicator SDO and a new ADR.
- A stored Sighting (for cross-Incident views or sightings reported by partners) remains possible later and would need its own ADR.

## Supersedes
None (amends ADR 0024)
