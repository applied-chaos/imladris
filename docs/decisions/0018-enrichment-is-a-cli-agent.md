# Decision: Enrichment runs as a CLI Agent, not on the server

Status: accepted
Date: 2026-12-04

## Context
Leading tools run enrichment on the server (TheHive with Cortex analysers). That would give the server holding all case data outbound calls and third-party API keys, and would bypass review of what comes back.

## Decision
- Enrichment is done by an Agent in the Python CLI. It reads Observations, calls third-party sources with keys held in the CLI config, uploads each response as Evidence, and submits an Import Bundle whose claims cite that Evidence.
- Its claims start `proposed` (ADR 0003). Verdicts are proposed by documented thresholds in the CLI config; clean results propose nothing.
- It obeys PAP: `RED` is never looked up, `AMBER` uses passive sources only. The PAP that allowed each lookup is recorded in the Chain of Custody.
- It skips an Observation looked up from the same source within 7 days unless told to refresh, judged from Evidence already in the Incident.
- Default sources are free ones: RDAP, AbuseIPDB, GreyNoise Community, Shodan InternetDB and Mnemonic passive DNS. VirusTotal is supported but off by default, because its public API terms restrict business use.

## Consequences
- No outbound calls or third-party keys on the server; ADR 0005 holds without exception.
- Enrichment is not automatic; someone runs the Agent.

## Supersedes
None
