# Decision: STIX export details left open by ADR 0021

Status: accepted (amended by 0030: sightings and observed-data)
Date: 2026-12-04

## Context
ADR 0021 fixes the mapping of Observations, Findings, Hosts, Exposures, Evidence, Verdicts, Citations and authors. Building it needed choices it does not make: how Events, Relationships and Reference Links appear, how extensions are declared, who may export, and where the organisation's name comes from.

## Decision
- Custom extensions are declared with STIX `extension-definition` objects (`x-imladris-claim`, `-verdict`, `-exposure`, `-export` as property extensions; `x-imladris-host`, `-evidence`, `-event` as new objects), because the 2.1 schema accepts nothing else under `extensions`. A bundle includes only the definitions its objects use.
- Events are `x-imladris-event` objects (ADR 0008 lists Event as ours), carrying skew-applied `time`, `recorded_time` and `observable_refs`. The Timeline export uses the same mapper.
- Observation Relationships are STIX `relationship` objects between exported observables. An Attributed-to Reference Link is exported in STIX direction (Intrusion Set `attributed-to` Threat Actor), a Uses link as source `uses` Attack Pattern. A File's Host becomes a `found-on` relationship.
- Observations, Relationships, Reference Links and Events need only to be accepted; Findings and Verdicts also need Support (ADR 0021). Everything is filtered by the Export Ceiling, and TLP leaves as TLP 2.0 marking definitions.
- Evidence is exported only when an exported claim cites it, with a custody summary of counts and times, never who or what detail.
- Any Viewer or above who is a person may export; naming individuals needs a Lead. Closed Incidents may be exported.
- The organisation name is the `STIX_ORGANISATION` setting (default `APP_NAME`), not a database setting.
- Pushing to TAXII is a CLI command that posts an exported bundle to a TAXII 2.1 collection in batches.

## Consequences
- Consumers that ignore extension definitions still get standard observables, indicators, notes and relationships.
- Changing the organisation name changes the organisation identity's id; consumers see a new identity.
- An Admin setting for the organisation name is later work.

## Supersedes
None
