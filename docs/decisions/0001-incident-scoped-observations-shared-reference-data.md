# Decision: Observations are scoped to one Incident; Reference Data is shared

Status: accepted
Date: 2026-12-03

## Context
Hosts, IP addresses, accounts and files look like a natural shared inventory across Incidents. But what an analyst observes is time-bound, specific to the investigation and may be wrong. A shared row edited in one Incident would silently change another. Some facts (CVEs, known Threat Actors) do hold everywhere.

## Decision
Every Observation belongs to exactly one Incident. Reference Data (CVEs, known Threat Actors) is shared across Incidents. The Incident is the access-control boundary. Cross-incident correlation is a query that matches natural keys (IP address, hash, hostname, CVE id), not shared records.

## Consequences
- The same host appears as separate records in separate Incidents; this is deliberate, not duplication to be "fixed".
- Permissions are granted per Incident, which keeps sensitive investigations isolated.
- Cross-incident search needs natural-key indexes rather than foreign keys.

## Supersedes
None
