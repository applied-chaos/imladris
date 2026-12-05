# Decision: NVD is a Reference Data source, loaded in bulk from its feeds and kept current incrementally

Status: proposed
Date: 2026-12-05

## Context
Exposures may only name CVEs that exist as Vulnerability Reference items (ADR 0028), and today the only CVE source is the CISA KEV catalogue (about 1,400 entries). ADR 0034's Agent will match far more CVEs than KEV holds, and analysts recording Exposures by hand hit the same wall. NVD holds every CVE (around 300,000) with descriptions, CVSS, CWE and CPE applicability, published as yearly JSON 2.0 feeds plus a `modified` feed, and through the CVE API 2.0 with `lastModStartDate`. ADR 0011 already lets the server download shared vocabulary for Reference Data (`reference-data:import attack|kev`), never Incident data.

## Decision
- **Source**: `ReferenceSource::Nvd`. One command does the right thing: `php artisan reference-data:import nvd --as=USER` loads every yearly feed on the first run, and afterwards only what changed since the last succeeded NVD import (the API with `lastModStartDate`, in windows of at most 120 days, or the `modified` feed when the gap is under 8 days). `--full` forces a reload, `--since=YEAR` limits a first load, `--cve=CVE-...` (repeatable) loads single CVEs. The CLI gets `imladris reference-data import nvd` with the same options, which asks the server to run it (Lead or Admin), so nobody needs shell access to the container.
- **Schedule**: an optional daily run through the Laravel scheduler (`REFERENCE_NVD_SYNC=daily`, off by default, `REFERENCE_NVD_AS` names the Lead or Admin recorded as Author); the `cli` image already runs the scheduler. `NVD_API_KEY` raises the API rate limit; feeds need no key.
- **What is stored**: one Vulnerability item per CVE with `external_id` the CVE id and `stix_id` `Ids::own('vulnerability', CVE)`, the same id KEV uses, so both sources land on one item. NVD writes `description`, `cvss_score`, `cvss_vector`, `cvss_version`, `cwe`, `published`, `last_modified`, `vuln_status` and `cpes` (the distinct vulnerable CPE match strings, without version ranges or configurations; matching stays with NVD per ADR 0034). KEV keeps its own keys (`products`, `kev_added`, `kev_due`, `known_ransomware_use`). Each source writes only its own keys, so neither overwrites the other; `LoadStixBundle` already merges `details`. `Rejected` CVEs are tombstoned if present and never created.
- **Volume and restartability**: the job streams each feed (gzip, JSON parsed incrementally, never held whole in memory) and commits one transaction per feed or API window, recording progress on the `ReferenceImport` row (`progress`: feeds or windows done). A retry or rerun skips finished parts and natural-key matching makes repeats change nothing, so a crash mid-load converges. Items are audited like every Record (ADR 0002); an unchanged CVE writes no audit row, so incremental runs stay small, and the first full load writes one `created` row per CVE, which is accepted.
- **Visibility**: the Reference Data page shows `last_sync` per source (already there for others) with counts created, updated and unchanged, and the Vulnerability list filters by CVSS range, KEV membership and `vuln_status`.
- **Agent path in ADR 0034**: a matched CVE missing from Reference Data (published since the last sync) is listed with `imladris reference-data import nvd --cve=...`; with the daily sync on, this is rare.

## Consequences
- Recording an Exposure by CVE works for any published CVE, and KEV items gain CVSS and descriptions without losing their KEV facts.
- A first load is large (hundreds of thousands of rows plus their audit rows) and takes minutes; it runs on Horizon, not in a request, and can be limited with `--since`.
- The server makes outbound calls to NVD, as it already does for ATT&CK and KEV under ADR 0011; deployments that block egress use the CLI to fetch the feeds and upload them (`--file`, as for the other sources).
- Storing CPE match strings without ranges keeps rows small and is enough to show "affects" on the Vulnerability page; it is not used to decide Exposures.

## Supersedes
None (extends ADR 0011 with NVD; ADR 0034 relies on it)
