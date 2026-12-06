# Decision: Rolling back an Import with the Imports that depend on it

Status: proposed
Date: 2026-12-06

## Context
Import rollback (ADR 0020) undoes one Import. When later Imports refer to records an earlier one created (an EVTX Import's Events link Hosts from an nmap Import, an Enrichment Import's Verdicts sit on its IP Addresses), undoing the earlier one leaves the later ones resting on tombstones, and the user has to work out the order and roll each back by hand. Dev Snapshots (ADR 0027) do it in one step but are local only, cover the whole database and bypass the append-only triggers, so they cannot be used on a shared server.

## Decision
- **Dependent Import**: starting from the chosen Import (the root), the set grows until nothing more joins. A live, succeeded, not rolled-back Import of the same Incident joins when any of its ledger rows (`import_records`) points at a record created by an Import in the set (it matched it), or when a record it created is a live claim that depends on such a record by the rules `RollbackImport::dependents()` already uses (Relationship end, Verdict, Event link, Clock Skew, Reference Link source, Course of Action target, Indicator link, Finding Citation). Later Imports that refer to nothing in the set stay.
- **Blockers**: a live dependent claim that no Import in the set created (a person's or an Agent's direct work, or a record of an Import already rolled back and restored by hand) blocks the operation. The preview lists blockers with code, kind, Author and what they rest on; confirming answers 409 `CodedConflict` naming them while any remain. The user withdraws or re-points them first.
- **Who**: a human Lead of the Incident only, even when the caller authored every Import in the set. Single-Import rollback keeps ADR 0020's rule (Lead or human Author).
- **One operation**: confirming takes `{confirm: "IM-001", with_dependents: true}` and, in one transaction with every Import of the Incident locked in code order, rolls each Import in the set back newest first through the same `RollbackImport` path, all at one `rolled_back_at`. It writes one `ImportRollback` Record (Incident, root Import, the Import codes in rollback order, the Lead), audited like any Record, and each Import row gains `rollback_id`. Evidence is untouched (ADR 0020). Nothing outside the Incident is read or written; no snapshot, no trigger bypass.
- **Restore**: unchanged. Each record is restored from its own Import, and the existing order checks (restore what it needs first) apply across Imports.
- **Preview**: `GET .../imports/{IM}/rollback-preview?with_dependents=1` answers the Imports in rollback order, each with its counts, plus `blockers`. The web Import page and `imladris imports rollback IM-001 --incident INC-0001 --with-dependents` show it and confirm it.

## Worked example
INC-0001 has:
- IM-001 (nmap): creates HO-001, IP-001, SV-001.
- IM-002 (EVTX): creates EVT-001 linked to HO-001, and PR-001.
- IM-003 (Enrichment, an Agent): creates VD-001 on IP-001.
- IM-004 (CSV): creates EVT-002 linked to PR-001 (from IM-002).
- IM-005 (nmap of another subnet): creates HO-002 only.
- Alice (Analyst) records RL-001 by hand, HO-002 `related-to` HO-001.

Preview of IM-001 with dependents: IM-002 joins (EVT-001 links HO-001), IM-003 joins (VD-001 on IP-001), IM-004 joins (EVT-002 links PR-001 from IM-002, now in the set). IM-005 refers to nothing in the set and stays. Rollback order IM-004, IM-003, IM-002, IM-001. Blockers: RL-001 (alice, rests on HO-001). Confirm answers 409 naming RL-001. After Alice withdraws RL-001, the Lead confirms: one `ImportRollback` row lists `[IM-004, IM-003, IM-002, IM-001]`, all four Imports share one `rolled_back_at`, and HO-002 stays live. Restoring HO-001 from IM-001 works; restoring EVT-001 from IM-002 before HO-001 answers 409 `Restore HO-001 first`.

## Consequences
- The common "undo this bad sequence" case works on a shared server, audited, and each record can still come back.
- Blockers make the Lead deal with people's direct work explicitly instead of leaving it on tombstones.
- Computing the set walks the ledger per round; at the supported Import size (about 5,000 records) and a handful of Imports this is a few queries per round.

## Supersedes
None (extends ADR 0020)
