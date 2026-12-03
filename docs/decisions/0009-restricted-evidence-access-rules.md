# Decision: Restricted Evidence access rules

Status: proposed
Date: 2026-12-03

## Context
Restricted Evidence is visible in content only to its named members. Two gaps let access change without a deliberate decision. A removed member's `evidence_named_member` rows survived, so re-adding them silently restored access. And a Lead who is not named could name themselves, or lift the restriction, then read the content, with nothing but the audit log to show it.

An item with no active named rows is unrestricted, so deleting the last named member's row would also publish the item.

## Decision
- A Lead who is not named manages access but cannot see content until they name themselves. Naming oneself is allowed, because an Incident must stay recoverable when its named members have left.
- Every change of the named list, and every lift, appends a `restriction_changed` entry to the Chain of Custody. Members who are not named see these entries (never the names); the entry says when a Lead who was not named added themselves or lifted the restriction.
- Removing a member from the Incident soft-deletes their named rows. Re-adding them grants nothing back.
- Removing a member who is the only one named on an item is refused with 409 naming the items. A Lead first restricts those items to someone else.
- Changing the named list stays Lead only, and replaces it as a whole. An empty list is refused; lifting is a separate, explicit operation.
- Superseding an item needs access to its content, as Redaction does.

## Consequences
- Self-granted access is visible to every member in the custody chain and to Leads in the audit log, so it is accountable rather than prevented.
- Removing a departing member can need a preparatory step. That is deliberate: the alternative publishes the item or strands it.
- The custody action list gains a value; the web UI and CLI show it.

## Supersedes
None
