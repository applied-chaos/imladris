# Decision: Observation kinds for host activity, network, email and infrastructure, with typed references and bounded telemetry

Status: accepted
Date: 2026-12-05

## Context
EVTX, Sysmon, proxy and mail sources describe processes, connections, registry values, URLs and messages, but imladris has no kinds for them: parsers flatten them into Event descriptions, so an analyst cannot link, cite, merge, judge or export them (#70). STIX 2.1 has an SCO for each (`process`, `network-traffic`, `windows-registry-key`, `url`, `email-addr`, `email-message`, `autonomous-system`, `mutex`, `x509-certificate`) and models most links between them as `_ref` properties, not relationships.

Today an Observation holds at most two references, the `host_id` and `target_id` columns, each one code. The new kinds need more (a Process names its Host, image, user and parent) and lists (an Email Message's recipients and attachments). Host telemetry is also orders of magnitude larger than anything imported so far: one busy Host logs thousands of process starts an hour.

ADR 0008 binds names and vocabularies to STIX where an equivalent exists. ADR 0028 adds `software` (`SW`).

## Decision
- **Kinds and prefixes** (two letters, as `[A-Z]{2}-\d+` validation and `ReviewKind::forCode()` expect; none collides with `HO IP DN NW SV FI UA ID TA EX SW` or the record prefixes `RL VD LK FD EVT CS IM RP EV`, and `IN`/`CA` stay free for a future Indicator or Action record):

| Kind | Prefix | Fields (references in bold) | Natural key |
|---|---|---|---|
| `process` | `PR` | **`host`** (required), **`image`** (File), **`user`** (User Account), **`parent`** (Process), `pid`, `process_guid`, `created_time`, `command_line`, `cwd`, `integrity_level` | (host, `process_guid` lower-cased); else (host, `pid`, `created_time`); else (host, image, SHA-256 of `command_line`, `created_time`). One of `process_guid` or `created_time` is required |
| `network_traffic` | `NT` | **`src`**, **`dst`** (IP Address or Domain Name; `dst` required), **`process`** (Process), `src_port`, `dst_port`, `protocols` (list, lower-case, STIX order such as `ipv4`, `tcp`), `start` (required), `end`, `bytes_out`, `bytes_in`, `packets` | (src, dst, `dst_port`, `protocols`, `start`) |
| `registry_key` | `RK` | **`host`** (required), `key`, `value_name`, `value_data`, `data_type` (STIX `windows-registry-datatype-enum`), `modified_time` | (host, `key` lower-cased, `value_name` lower-cased); `value_name` empty for the key itself |
| `url` | `UR` | `value` | canonical value |
| `email_address` | `EA` | `value`, `display_name` | lower-cased address |
| `email_message` | `EM` | **`from`**, **`sender`**, **`to[]`**, **`cc[]`**, **`bcc[]`** (Email Address), **`attachments[]`** (File), `message_id`, `subject`, `date`, `received_lines` (list) | `message_id` (angle brackets stripped, lower-cased); else SHA-256 of from, sorted to, `date` and subject |
| `autonomous_system` | `AS` | `number` (0 to 4294967295), `name`, `rir` | number |
| `mutex` | `MX` | **`host`** (optional), `name` | (host, `name`), or `name` without a Host; case kept (Windows mutex names are case-sensitive) |
| `x509_certificate` | `XC` | `sha256` (fingerprint, required), `sha1`, `serial_number`, `subject`, `issuer`, `not_before`, `not_after`, `subject_alternative_names` (list) | SHA-256 fingerprint |

- **Time in the key where identifiers recycle**: PIDs recycle, so a Process without a `process_guid` keys on its creation time; flows repeat between the same ends, so a flow keys on `start`. Times are stored in UTC to the millisecond. A process seen without a GUID or a creation time is not a Process record; the Event that mentions it keeps the detail as text.
- **Canonical forms**: registry hives to their full names (`HKLM`, `\REGISTRY\MACHINE` become `HKEY_LOCAL_MACHINE`; likewise `HKCU`, `HKU` and `\REGISTRY\USER`, `HKCR`, `HKCC`), the rest of the path kept as written for display and lower-cased only in the key; URL scheme lower-cased, host canonical as a Domain Name (lower case, trailing dot dropped) or an IP Address, default port and fragment dropped, path and query kept as is; addresses and fingerprints lower-cased.
- **Typed references or Relationships**: a link read off the same artefact that records the observable, and that STIX models as a `_ref` property, is a typed reference field like `host` and `target`: Process `image`, `user`, `parent`; flow `src`, `dst`, `process`; message `from`, `to`, `attachments`. It is part of the Observation, validated by `Drafts::make()`, versioned and audited with it, and is not reviewed on its own. A claim about behaviour or attribution (drops, beacons to, belongs to an AS, owned by a person) comes from analysis or another source and stays a Relationship with its own Citations and Review State, even where STIX has a property for it (`belongs_to_refs`, `email-addr.belongs_to_ref`), because a property cannot carry a claim.
- **Storing references**: `host_id` and `target_id` stay columns (natural keys, the partial unique index and existing participants rely on them). Every other reference, single or list, is a row in one `observation_references` table (Observation, field, position, referenced Observation, foreign key). `KindDefinition::references()` declares each field's kinds and whether it is a list; `key()` receives the resolved references. The Observation's audit snapshot and History include its references by code, so a reference change is an Observation change with a `version` like any field. Cross-field checks: a Process's `parent` and `image`'s Host match its own Host, a Process is never its own ancestor.
- **URL to Domain Name is derived**: the Domain Name or IP Address whose natural key equals a URL's host is found on read, never stored, so it follows later records and Merges without a participant. No Relationship type joins them.
- **Extra properties on existing kinds** (STIX names): User Account `user_id` (SID upper-cased, or UID), `display_name`, `is_privileged`, `is_service_account`, `account_created`, `account_last_login`; natural key unchanged (`account_type|login`), so a renamed account stays two rows and Merge is the remedy. File `ctime` (creation, as in STIX, not Unix change time), `mtime`, `atime`, `mime_type`, `imphash`, `compile_time`, `signer`; times describe one copy, so they are accepted only on a File that names its Host, and NTFS `$MFT` entry or `$FILE_NAME` times stay in Events. Host `mac_addresses` (list, lower-case colon form), not a kind.
- **Infrastructure type**: IP Address, Domain Name, Host and URL take `infrastructure_types`, a list from STIX `infrastructure-type-ov` (`command-and-control`, `staging`, `exfiltration`, `phishing`, `hosting-malware`, `anonymization`, `botnet`, `reconnaissance`, ...), changed like any attribute. There is no `victim` value: being attacked is said by `targets` and `compromises`. No Infrastructure record: grouping several observables into one piece of infrastructure needs its own ADR when a case asks for it.
- **Relationship vocabulary** (#79), each a claim like the existing types; pairs for a kind are added with that kind:

| Type | Pairs | Name |
|---|---|---|
| `drops` | File to File, Process to File | STIX |
| `downloads` | File to File, Process to File | STIX |
| `delivers` | URL to File, Email Message to File | STIX |
| `beacons-to` | File, Process, Host to IP Address, Domain Name, URL | STIX |
| `exfiltrates-to` | Host, Process to IP Address, Domain Name, URL | STIX (malware to infrastructure); not ours as #79 assumed |
| `variant-of` | File to File | STIX |
| `impersonates` | Domain Name, Email Address to Identity | STIX |
| `contains` | Email Message to URL (links in the body) | ours |
| `belongs-to` (widened) | IP Address, Network to Autonomous System; Email Address to User Account | STIX |
| `owns` (widened) | Identity to Email Address | STIX |
| `compromises` (widened) | Threat Actor, File to IP Address, Domain Name | STIX |
| `resolves-to` (widened) | Domain Name to Domain Name (CNAME) | STIX |
| `uses` (widened) | Threat Actor to URL, Email Address | STIX |

  STIX suggests most of these between SDOs (`malware`, `infrastructure`); its `relationship_type` is an open vocabulary and any object may be joined, so we keep the STIX name where the meaning matches (ADR 0008). Process ancestry, image and user are typed references, so there is no `child-of`, `executes` or `created-by`.
- **Bounded telemetry**: an Incident is not a log store; the raw source stays in Evidence. Parsers emit a Process, Network Traffic or Registry Key only for a source event they also emit as an Event, which links to it, and only for the event IDs selected (the existing defaults plus `--event-id`). A parent Process is emitted from the child's own fields (Sysmon `ParentProcessGuid`, `ParentImage`, `ParentCommandLine`), one level only, never by walking the log. An image File is emitted once per hash or path. No parser imports every process, connection or registry write in a log, and aggregated flow sources (NetFlow, firewall CSV) go through `parse csv` mappings the analyst filters. Bundle ids are derived from the source record (as `evt-<sha8>-<record id>`), so a re-run matches.
- **Imports**: the generic Observation handler takes the kinds. Every reference field, list elements included, accepts a bundle id or an existing code, and `RecordHandlers::ordered()` sorts Observations topologically over all reference fields (a Process parent chain included; a cycle refuses the bundle). The schema does not enumerate kinds, so `bundle_version` stays `2.0` and only the `data` description changes.
- **Merge**: one `ReferencesParticipant` repoints every `observation_references` row from the absorbed Observation to the survivor, and merges a referrer into its twin when its natural key then collides (as `ReferrersParticipant` does for `host`); its snapshot lets `reverse()` restore each row. `HostedParticipant` gains Process, Registry Key and Mutex. Relationships, Event links, Verdicts and Citations are already kind-generic.
- **STIX export**: each kind becomes its SCO (`process`, `network-traffic`, `windows-registry-key` with one entry in `values`, `url`, `email-addr`, `email-message` with `body_multipart` parts whose `body_raw_ref` is the attachment `file`, `autonomous-system`, `mutex`, `x509-certificate`), ids from `Ids::standard()`, except `process`, which STIX gives no contributing properties and so uses `Ids::own('process', id)` to stay deterministic (ADR 0021). Typed references become `_ref` properties; Host references, which STIX has no property for on these types, become `found-on` relationships as for Files. A reference to a record that does not leave (not accepted, above the Export Ceiling) is dropped from the SCO; an SCO STIX cannot express without it (a flow with neither end) is left out and counted in `omitted_above_ceiling`. User Account and File properties map to `user-account` and `file` (`windows-pebinary-ext` for `imphash` and `compile_time`; `signer` is not exported); `mac_addresses` go on `x-imladris-host`; `infrastructure_types` exports as an `infrastructure` SDO per Observation (`Ids::own`, the Observation's markings) with `consists-of` to its observable. Malicious Verdicts gain patterns for URL, Email Address, Registry Key, Mutex, X.509 Certificate and Autonomous System; Processes, flows and messages get none until patterns are authored rather than derived.
- **UI**: every new kind's create and edit form goes through `/impeccable distill` and `/impeccable layout` before merge. By default it shows only the fields that identify the observable (the natural-key fields and the references they need); the rest is disclosed progressively. Most records arrive by Import; the forms are for occasional manual entry and correction, and must not turn a one-field task into a twelve-field one.

## Consequences
- Event descriptions become links: a Finding can cite the Process that ran a command, and a Verdict can judge a URL, not just its Domain Name.
- Two link mechanisms coexist by rule: typed references for what the artefact states, Relationships for what someone concludes. Reviewers see fewer, more meaningful claims; a wrong typed reference is corrected by editing the Observation.
- `observation_references` touches Drafts, History, the presenter, Merge, the graph and the bundle importer at once; that is the cost of not adding a column per field.
- Attribute times (`created_time`, `start`, `modified_time`, MACB) are stored as the source recorded them. Clock Skew applies only to Events, so the Event linked to a Process is the place to read corrected time.
- The same process logged by 4688 and Sysmon 1 can become two Processes (no GUID in 4688, slightly different times); Merge is the remedy.
- Adding `user_id` to an exported User Account changes its STIX id (a contributing property); consumers see a new object once.
- Incidents grow by what analysts and Events need, not by log volume; a search for an unlinked process goes to the Evidence or the SIEM.

## Supersedes
None
