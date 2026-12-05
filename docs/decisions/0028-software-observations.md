# Decision: Software is an Observation of a product, installed on Hosts through Relationships, and Exposures can target it

Status: proposed
Date: 2026-12-05

## Context
Investigations keep asking "which Hosts run product X version Y, and is that version exposed to CVE-Z?". Today a product is only free text on a Service (`product`, `product_version`), an Exposure targets one Host or one Service, and STIX export has no `software` SCO. The same vulnerable version on ten Hosts needs ten Exposures, none of them comparable, and nothing ties Reference Data Vulnerabilities to the product they affect.

STIX 2.1 models `software` as a product (deterministic id from `name`, `cpe`, `swid`, `vendor`, `version`), not as an installation; imladris Hosts are `x-imladris-host` SCOs (ADR 0024).

## Decision
- **Kind**: a new Observation kind `software` (code prefix `SW`, `SW-001`) describing a product at one version, not an installation. Fields: `name` (required), `vendor`, `version`, `cpe` (CPE 2.3 formatted string, validated and lower-cased), `swid`, `languages`. Natural key: the CPE when given, else `vendor|name|version` lower-cased with whitespace collapsed. It has no `host`.
- **Installation is a claim**: a new `RelationshipType::InstalledOn` (`installed-on`, Software to Host), recorded, cited and reviewed like any Relationship, so "this Host runs X" rests on Evidence. A Service may name the Software behind it through an optional `software` reference (Software code); `product`/`product_version` stay for products not yet identified, and no data is migrated.
- **Exposures on Software**: Exposure `target` accepts Software as well as Host and Service, and `Affects` gains (Exposure, Software). An Exposure on Software is stated once; the Hosts it reaches (through `installed-on`, or a Service naming the Software on that Host) are derived on read, never stored, the way Clock Skew is applied on read. A derived reach is not a claim and is not reviewed; it is only as strong as the Exposure and the `installed-on` Relationship it passes through, and the Host page shows both codes.
- **Relationships**: `Exploits` and `Targets` gain Software where STIX allows it (`ThreatActor targets Software` is not added; Threat Actors target Vulnerabilities through Reference Links, see below). `Uses` gains (Threat Actor, Software) for tooling identified as a product.
- **Reference Links to Vulnerabilities**: `targets` from a Threat Actor, Event or Finding to a Vulnerability Reference item, the same claim model as ADR 0008's `uses` and `attributed-to` links.
- **Merge**: a Software Merge moves `installed-on` Relationships (already a participant), Exposures targeting it and Services naming it; the Exposure and Service participants are extended rather than new ones added.
- **STIX export**: Software becomes a `software` SCO with `Ids::standard()`; `installed-on` exports as a relationship SRO from the `software` to the `x-imladris-host`; an Exposure on Software exports as today with the `software` as source. No `created_by_ref` on the SCO (ADR 0024).
- **Imports and parsers**: the generic Observation handler takes the kind without change. `parse nmap` records Software from `-sV` CPEs and links its Service to it; other parsers add it when their source names a product.
- **Forms**: the Software form, the Service `software` picker and the Exposure target picker go through `/impeccable distill` and `/impeccable layout` before merge. Most Software arrives by Import, so the form shows `name`, `vendor` and `version` (or a CPE that fills them) by default and discloses the rest.
- **Later, not decided here**: CPE applicability on Vulnerability Reference Data (from NVD) to suggest Exposures for recorded Software. That needs its own ADR because it creates proposed claims automatically.

## Consequences
- One Exposure covers every Host running a version, and reach changes as `installed-on` claims are accepted or rejected, without rewriting Exposures.
- Two ways to say a Service runs a product (free text and the `software` reference) coexist until free text is retired; the UI and parsers prefer the reference.
- Derived reach must be computed on Host pages, the graph, search and Reports; Support of a Finding citing an Exposure on Software does not depend on reach, only on the Exposure.
- Natural keys without a CPE depend on consistent vendor and version strings; Merge is the remedy for duplicates.

## Supersedes
None
