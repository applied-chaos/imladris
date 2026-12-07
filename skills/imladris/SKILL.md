---
name: imladris
description: Work an incident in Imladris through the `imladris` CLI. Use when recording or reading an Incident's Evidence, Observations, Events, Relationships, Verdicts, Findings, Courses of Action or Indicators, loading tool output (nmap, EVTX, Linux logs, CSV) as an Import, enriching Observations, reviewing proposed claims, or checking whether a Finding is Supported.
---

# Imladris

Imladris is an Incident Case Record: every conclusion traces back to the Evidence behind it. You work it through the `imladris` CLI. For flags and arguments, `imladris <group> <command> --help` is the source of truth; this skill carries the model the help cannot show.

## Connect and know who you are

1. The CLI reads `IMLADRIS_URL` (the server) and `IMLADRIS_TOKEN`. An Agent works with a token a person issued (`imladris agents issue INC-0001 agent:<name>`); a person signs in with `imladris login` and approves the code in a browser.
2. Run `imladris auth whoami`; a name starting `agent:` means you are an Agent. That picks your branch:
   - **Agent**: bound to the one Incident the token names, with Analyst rights there. Every record you create is a `proposed` claim a person reviews. You cannot review, Merge, loosen markings, manage members, change Incident Status, or generate Reports and STIX exports; ask a person.
   - **Person**: your role in each Incident (Viewer, Analyst, Lead) decides what you may do; your claims start `accepted`. Read [references/people.md](references/people.md) before reviewing, changing markings, or exporting.
3. Put `--json` before the group (`imladris --json findings list INC-0001`) whenever you parse output. A refusal exits 1 with the server's message on stderr.

## The model

- **Codes** name everything: `INC-0001`, `EV-001` (Evidence), Observations by kind (`HO-` Host, `IP-`, `DN-` Domain Name, `NW-` Network, `SV-` Service, `FI-` File, `UA-` User Account, `ID-` Identity, `TA-` Threat Actor, `EX-` Exposure, `SW-` Software), `RL-` Relationship, `VD-` Verdict, `LK-` Reference Link, `EVT-` Event, `CS-` Clock Skew, `FD-` Finding, `IN-` Indicator, `IM-` Import, `RP-` Report, `REF-AP-0001` and the like for Reference Data. Pass codes, never names or ids.
- **Claims and Citations.** Observations, Relationships, Verdicts, Reference Links, Events, Clock Skews, Findings, Courses of Action and Indicators are claims. A claim proves itself by Citations: pointers to Evidence (or, for a Finding, to other claims), each with a stance (`supports` or `refutes`), and ideally a locator (line range, record id) and an excerpt. Evidence first, then the claim that cites it.
- **Supported** means every Citation chain ends in Evidence with nothing rejected or circular on the way; **Refuted** means counted refuting Citations at least match supporting ones. Support is computed on every read (`findings show`, `findings list --support`). A person can accept a proposed claim only when it is Supported (Observations and Clock Skews excepted).
- **Versions.** Every edit and delete takes `--version`, the version you last read. A stale one is refused with 409 and the record as it stands now: re-read it, decide again on the current state, then retry with its version.
- **Nothing is erased.** Deletes tombstone and stay in the audit log; Evidence is immutable (superseded or redacted, never edited). A closed Incident refuses every write (423) until a Lead reopens it.
- **Markings.** TLP says who may see a record outside Imladris, PAP what may be done with it. Leave both unset to inherit the Incident default; you may only make a record stricter. PAP `RED` never leaves Imladris, so it is never looked up in third-party sources.
- **Restricted Evidence** shows only its hash to members not named on it, and Agents are never named. Cite it by code if a person told you to; never ask for its contents.

## Working an Incident

1. **Orient.** `incidents show`, `records list` (every type at once, `--filter`, `--limit`, `--offset`), `observations list` (`--kind`, `--q`, `--filter` with `kind`, `attr`, `ip`, `verdict`, `related`, `seen`, `cve` and more; grammar in [references/records.md](references/records.md)), `findings list --support unsupported` (or `--filter 'confidence:>=60 -tag:noise'`), `evidence list --filter 'status:registered'`, `timeline show`, `events list` (`--filter` terms plus the Timeline flags, paged; `--json` is `{total, matched, offset, limit, events}`), `review list`. Reuse a saved filter with `--saved NAME` on any list (`filters list|save|delete --list L`, see [references/records.md](references/records.md)). Know what is already recorded before adding anything.
2. **Collect Evidence.** `evidence add CODE FILE --title --source --method` for every file, log extract or command output you rely on, with `--collected-at` and `--collected-by` saying when and by whom it was really collected (the defaults are now and you). Provenance you were not told (collection time, a log's year or timezone) is asked of the person who handed it over; if you must go on without it, write the assumption into the record's description and the hand-over. Large files stay `pending` until the server re-hashes them: wait until `imladris --json evidence show CODE EV-xxx` gives `"status": "registered"` before citing it.
3. **Record what was seen**, citing as you go:
   - Observations: search with `observations list --q` first; natural keys are unique per Incident, so the same address twice is refused. Two records of one thing need a person's Merge.
   - Relationships: `relationships types` lists the vocabulary and the kinds each type joins.
   - Events: the time as the source recorded it, with a timezone, `--precision` no finer than the source gives, `--original` and `--zone`. Clock Skew corrects a Host's clock; never adjust times yourself.
4. **Claim.** Cite Evidence directly: a proposed claim you cite (your own Events included) counts toward Support only once a person accepts it. Verdicts need at least one supporting Citation. Findings state one conclusion each and cite the Evidence, Events, Relationships or Findings they rest on. Give every Event a one-line `--title` (plain text, up to 200 characters), and say who acted (`--actor`), how you know (`--basis`; `measured` only when read from a log) and which way it went (`--source`, `--target`) rather than Tags such as `basis:measured`; `--description` is optional markdown detail (also `@FILE`), and other long text fields render as markdown too. Tie behaviour to ATT&CK with `events add --attack-pattern T1110.003` (or `--software S0154` for Malware and Tools) or `reference-links add`. Group records (Events, Observations, Findings, Indicators, Courses of Action, Relationships, Verdicts, Reference Links, Evidence, Clock Skews) with `--tag NAME` or `tags apply`, or in bulk with `tags add` (see references/records.md). File them under a fixed Category with `--category NAME` (`categories list` shows the choices).
5. **Prove it.** `findings show` and `review show` print the support chain. Done when every claim you made reads Supported (or deliberately Refuted), each Citation names its locator, no Evidence you cite is pending, and you can list every code you created.
6. **Hand over.** Report the codes you created and what each rests on; as an Agent, say they await review in `review list INC-0001 --agent agent:<name>`.

More than a handful of records, or output from nmap, EVTX, Linux logs or a CSV export: load it as one Import instead, per [references/bulk.md](references/bulk.md). For what each record type holds, cites and refuses, see [references/records.md](references/records.md).
