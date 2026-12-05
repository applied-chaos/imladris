# Decision: STIX Reference Data import is an exception to the Import Bundle rule

Status: accepted (Malware and Tool kinds added by 0031)
Date: 2026-12-03

## Context
ADR 0005 makes the Import Bundle the only bulk contract and says the server never parses raw artefacts. Reference Data (ATT&CK, NVD and similar STIX 2.1 sources, ADR 0008) is loaded through `POST /reference-data/import` and `imladris-server load-reference`, which parse STIX on the server. A review flagged this as an unrecorded second bulk path.

## Decision
Reference Data import of STIX 2.1 bundles is allowed as an exception to ADR 0005. It loads shared vocabulary (Threat Actors, Attack Patterns, Vulnerabilities and their Relations), never Incident data, Evidence or Observations. Everything that belongs to an Incident still enters only as an Import Bundle.

## Consequences
- Public STIX feeds load without a translation step into Import Bundles.
- The server parses one external format (STIX 2.1), so its parser is part of the attack surface; it is limited to Admin and Lead callers and to Reference Data tables.
- Any further bulk path for Incident data needs a new ADR, not an extension of this one.

## Supersedes
None (amends ADR 0005 for Reference Data only)
