# Decision: Resolve Entities before registering them; merge by redirect, split by moving identifiers

Status: accepted
Date: 2026-12-09

## Context
FR-03 requires a registry of all known servers, applications and identities, with historical aliases kept and merge/split decisions audited. Hostnames get reused and IP addresses move between machines, so matching identical identifiers automatically would merge different machines. Agents registering what they see would also create duplicates unless something stops them.

## Decision
- An Entity has **Entity Identifiers**: namespace (`hostname`, `ip`, `aws_instance_id`, `fqdn`, `username`, …), value, validity window, source.
- `resolve_entity` finds Entities by (namespace, value) at a time and **never creates one**.
- `register_entity` refuses (409, returning the match) an identifier that is already active on another Entity in an overlapping window. Agents resolve first, then register.
- **Merge** B into A: a Revision on B marks it merged into A. Existing references to B stay as written and resolve to A in views and queries.
- **Split**: create a new Entity and move identifiers to it through Revisions, with a rationale.
- Merge and split need the Investigator Role and are audited; nothing merges automatically.

**Worked example.** `10.0.0.5` was WEB-03's address until 2026-09-30, then DB-02's. An agent observing a connection from `10.0.0.5` on 2026-10-14 resolves to DB-02. Separately, two agents registered `ENT-88` (`hostname=db02`) and `ENT-91` (`aws_instance_id=i-0abc`), which turn out to be the same machine. Priya merges `ENT-91` into `ENT-88`, and Assertions citing `ENT-91` now show under DB-02.

## Consequences
- Every query that follows Entities must follow merge redirects (at most one hop, because merges collapse chains).
- Wrong merges are undone by a split with a rationale, not by deleting history.

## Supersedes
None
