# Acting as a person

What only people may do. Your role in the Incident (`members list`) sets the limits: Viewer reads; Analyst records and reviews; Lead also manages members, markings, Incident Status and Reports.

## Reviewing proposed claims

`review list` (filter `--kind`, `--agent`, `--import`, or `--filter` with `kind`, `agent`, `author`, `import`, `state`, `tag`, `category`, `highlighted`; counts ignore it; `verdicts list` and `relationships list` take `--filter` too, grammar in [records.md](records.md)), `review show` for the claim, its Citations and the Findings relying on it. Accept only what is Supported: several codes at once are all accepted or none. Reject with `--reason`, which the Author sees; Findings relying on a rejected claim become Unsupported. Your name goes on the decision; the claim keeps its Author.

## Agents

`agents issue INC-0001 agent:<name> --days 30` mints a token bound to that Incident, shown once (at most 90 days); hand it over as `IMLADRIS_TOKEN`. `agents list` shows use; `agents revoke` ends it.

## Merging Observations

`observations merge INC-0001 HO-007 --into HO-002 --preview` compares the two; run it again without `--preview`, with both `--version`s, a `--cite` for the `duplicate-of` claim, and `--keep FIELD=survivor|absorbed|both` for every conflict it listed. Relationships, Services, Files, Verdicts, Events and Citations move to the survivor. `unmerge` reverses it exactly; a later Merge of the survivor must be reversed first.

## Markings

`markings set CODE RECORD --version N --tlp ... --pap ...`. Anyone may make a record stricter; only a Lead may loosen one. TLP decides exports; within the Incident, restrict access with Restricted Evidence (`evidence restrict`, Lead only), never with TLP.

## Incident Status and closing

`incident-status set` (Lead) moves between open, contained, eradicated, recovered and closed, writing a status Event. Closing makes the Incident read-only and starts its Retention Period; `incident-status reopen` undoes it.

## Exports

Every export leaves out what is above its Export Ceiling (`--ceiling`, a TLP; default the Incident's) and all Restricted Evidence, and says how many it left out. Each is rendered in the background; the CLI waits and checks the file against the SHA-256 the server recorded.

- Report: `report generate` (Analyst or Lead) takes accepted, Supported Findings and Events (`--exclude CODE` repeatable leaves eligible items out, `--events highlighted|all` picks Events, `--finding-order CODE` (repeatable) sets Finding print order, `--layout table|grouped` sets Events as one table with a Category column or grouped under Category headings; ineligible codes are refused); a Lead approves it (`report approve`); only then `report export --format markdown|pdf`.
- Timeline: `timeline export` with the same filters as `timeline show`; CSV, JSON, PDF or STIX.
- STIX: `stix export` (accepted claims; Findings and Verdicts only when Supported); `stix push` sends it to a TAXII 2.1 collection.
- Whole Incident as an Import Bundle: `incidents export` (Lead, no ceiling) for moving it to another Incident.
