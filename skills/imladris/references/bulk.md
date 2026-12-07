# Bulk loading: Imports

The Import Bundle is the only way to load many records at once. An Import is one batch from one source by one Author: reviewable and reversible as a unit.

## From tool output

Parsers run on your machine and send nothing; each writes a bundle you then push.

| Source | Command |
| --- | --- |
| nmap XML (`-oX`; `-sV` CPEs become Software installed on the Host) | `imladris parse nmap scan.xml --incident INC-0001 -o bundle.json` |
| Windows EVTX, Sysmon | `imladris parse evtx Security.evtx --incident INC-0001 -o bundle.json` |
| Linux auth.log, secure, journald JSON, syslog | `imladris parse linux auth.log --incident INC-0001 -o bundle.json` |
| Email message (`.eml`) | `imladris parse eml mail.eml --incident INC-0001 -o bundle.json` |
| Any CSV | `imladris parse csv export.csv --mapping map.yaml -o bundle.json` |

Each record cites the log as Evidence by line or record id. Upload it yourself first with `evidence add` and its real provenance, then pass `--evidence EV-001`; `--incident` uploads it for you with generic provenance (and reuses an item with the same hash). A parser records only the lines it recognises and skips the rest silently: compare its record count with the source before relying on it. RFC 3164 syslog has no year or zone: give `--year` and `--tz`. `parse eml` records the message, its addresses, attachments (as Files) and body URLs with a `contains` Relationship, citing headers and parts (`header:From`, `attachment:name`, `body:text/html`); it refuses a file with neither Message-ID nor From. A CSV mapping names the columns; see `parse csv --help`. For Network Traffic from a firewall or NetFlow export, copy `references/netflow-csv-mapping.yaml` (list, integer, reference and end-time settings).

## Push and check

1. `imladris imports push INC-0001 bundle.json`. Small bundles apply at once; large ones queue and the command waits for the outcome. A refused bundle changes nothing and lists every problem as `record <id>: <field>: <reason>`: fix them all and push again.
2. `imports show INC-0001 IM-001` gives counts and warnings; `imports records INC-0001 IM-001 --warnings-only` shows what to look at.
3. Records match existing ones by natural key, so pushing the same bundle again changes nothing, and a matched record only gains the bundle's new Citations. The same bytes pushed twice return the first Import.

## Writing a bundle by hand

`imladris imports schema` prints the JSON Schema (bundle version `2.1`); validate against it before pushing. Give each record a stable bundle id (`^[A-Za-z0-9][A-Za-z0-9_.:-]{0,63}$`, never shaped like a code such as `HO-001`); records refer to each other by bundle id or by an existing code. Evidence is never inside a bundle: upload it first and cite it by code plus `sha256`. Leave `tlp`/`pap` out unless the source knows better.

Every record takes `tags` (names; unknown ones become local Tags, a matched record gains them) and Events and Observations take a `category` from their list (refused when off it); both need bundle version `2.1`.

Event records take a `title` (plain text, one line, 1 to 200 characters; bundles below `2.1` refuse it) and an optional markdown `description`; a record needs one of the two, and the server derives a missing title from the description's first line. Give every Event a real title. In a `parse csv` mapping map `title` under `fields` (a column) or `defaults`; an event mapping needs a title or a description. Event mappings also take `actor_side`, `basis` and `confidence` (0 to 100) as fields or defaults; the bundle is then version `2.2` (bundles below it refuse them), else `2.1`.

## Review and undo

An Agent's Import lands `proposed`: `review list INC-0001 --import IM-001`. A person can accept every Supported claim of it with `imports accept INC-0001 IM-001`; a large Import is accepted by a worker, so it shows progress and waits (`--no-wait` returns at once, `imports accept-status` reads the run; a second accept while one runs returns that run). `imports rollback INC-0001 IM-001` previews what would go and which claims of others depend on it; adding `--confirm IM-001` tombstones what the Import created, keeping its Evidence. A Lead can add `--with-dependents` to take the later Imports that rest on it as well: the preview lists them newest first with counts, plus any claims made outside those Imports that block it (withdraw or re-point them first); `--with-dependents --confirm IM-001` rolls the set back as one operation. `imports restore` brings one record back, restoring Observations before the claims (from any Import) that use them.

## Enrichment

`imladris enrich run INC-0001` (with an Agent token) looks up the Incident's public IP Addresses and Domain Names in third-party sources, keeps each response as Evidence, and pushes one Import of proposed Verdicts that cite it. When an `rdap` response for an IP Address names its origin AS, the Import also proposes the Autonomous System and a `belongs-to` Relationship citing the same Evidence. It honours PAP: `RED` is never looked up, `AMBER` only in passive sources. Sources and API keys live in `~/.config/imladris/enrichment.yaml`; a lookup within 7 days is reused unless `--refresh`. Exit 1 means at least one lookup failed; a rerun converges.

`imladris enrich software INC-0001 [--observation SW-001] [--refresh]` (Agent token) asks NVD which CVEs apply to each live Software Observation whose `cpe` names a concrete version, keeps each response as Evidence (`NVD lookup of <cpe> (<code>)`) and pushes one Import of proposed Exposures (`suspected`, `confidence` 70 direct, 40 when NVD matches only through a platform requirement) citing it with the CVE id as locator. Software without a CPE or with a wildcard version is listed as not checked; `RED` is never looked up; `Rejected` CVEs are dropped. The server imports CVEs missing from Reference Data when it applies the Import (ADR 0035). Settings under `sources.nvd` (`key` lifts NVD's 5 requests per 30 s to 50) and `thresholds.nvd` (`direct`, `platform`); a rerun converges.
