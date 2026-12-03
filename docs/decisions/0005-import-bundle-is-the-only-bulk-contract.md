# Decision: The Import Bundle is the only bulk import contract

Status: accepted
Date: 2026-12-03

## Context
Agents and analysts will load data from many sources (EVTX, Sysmon, nmap, EDR exports, CSV). Parsing them on the server would tie releases to every source format and put untrusted file parsing on the system holding all case data.

## Decision
The server accepts bulk data only as a single, versioned Import Bundle (JSON or NDJSON with a published schema), using bundle-local ids for cross-references. Source-specific parsers live in the CLI or the agent and convert raw material into a bundle. The server never parses raw artefacts. Individual API endpoints remain for manual entry.

## Consequences
- One schema to validate, and every Import is reviewable and reversible as a unit.
- Parsers can be added or fixed without a server release.
- Clients carry the parsing burden; the bundle schema must be versioned carefully.

## Supersedes
None
