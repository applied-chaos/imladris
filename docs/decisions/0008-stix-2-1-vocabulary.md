# Decision: STIX 2.1 vocabulary where an equivalent exists

Status: accepted
Date: 2026-12-03

## Context
imladris records adversaries, techniques, weaknesses and observables that other security tools already describe in STIX 2.1 (OASIS). Private names for the same concepts make exchange lossy and force a translation layer on every export, import parser and analyst moving between tools. But STIX has no notion of Evidence, Citations, Review State or support, which are the point of imladris.

## Decision
Where STIX 2.1 has an equivalent for one of our concepts, we use its name, its properties and its vocabulary values throughout: glossary, UI, API, Import Bundle and exports. Concepts STIX lacks stay ours, layered on top as extensions.

| Ours | STIX 2.1 |
|---|---|
| Incident | `incident` |
| Threat Actor | `threat-actor` |
| Intrusion Set (new) | `intrusion-set` |
| Attack Pattern (was ATT&CK Technique) | `attack-pattern`, with an ATT&CK external reference |
| Vulnerability (was CVE) | `vulnerability`, with a CVE external reference |
| Identity (was Person) | `identity`, with `identity-class-ov` |
| User Account (was Account) | `user-account`, with `account-type-ov` |
| Domain Name (was Hostname) | `domain-name` |
| IP Address | `ipv4-addr` / `ipv6-addr` |
| Network | `ipv4-addr` / `ipv6-addr` holding a CIDR value |
| File | `file` |
| Relationship | `relationship` SRO; `relationship_type` uses the STIX names (`attributed-to`, `uses`, `targets`, `exploits`, `compromises`, `resolves-to`, `belongs-to`, `communicates-with`, `duplicate-of`, `derived-from`, `related-to`, ...) |
| Verdict values | `malware-result-ov`: `malicious`, `suspicious`, `benign`, `unknown` |
| Confidence | `confidence` 0–100, shown on the STIX None/Low/Med/High scale |
| Incident Report | `report` |
| Author | `created_by_ref` to an `identity` |

Ours, with no STIX equivalent: Evidence, Chain of Custody, Citation, Stance, Supported, Finding, Event, Clock Skew, Timeline, Review State, Import, Import Bundle, Host, Service, Exposure, Restricted Evidence, Redaction, Merge, Incident Status, Retention Period, Purge, and the roles. Relationship types STIX does not define (such as `logged-on-to`, `found-on`, `assigned-to`, `authenticated-as`) are ours and follow the STIX `relationship_type` rule: lowercase ASCII, digits and hyphens.

## Consequences
- Exports (ticket #15) can be valid STIX 2.1 bundles, with our extensions carried as STIX extensions.
- Merge records a `duplicate-of` Relationship rather than `same_as`.
- ADR 0006 still holds: there is no Indicator entity. Accepted `malicious` Verdicts are exported as STIX `indicator` objects.
- ADR 0005 still holds: the Import Bundle stays the only bulk contract, but its record types and relationship names follow this table.
- Glossary, mockups and ticket text must be renamed to match; old names go under _Avoid_.
- STIX revisions may add equivalents for concepts that are ours today; adopting them is a new ADR.

## Supersedes
None
