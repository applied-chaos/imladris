# Decision: Incident-scoped Roles, Agent Principals and IdP MFA

Status: accepted
Date: 2026-12-09

## Context
The PRD (§4) requires permissions scoped by Incident and capability, Agent identities distinct from people, and MFA for people. Today the shell has one global flag (`is_admin`) and admits people through the allowlist (ADR 0025).

## Decision
- **Admission is unchanged.** The allowlist still decides who may sign in.
- **Administrator** is global and comes from the allowlist flag or the OIDC Admin claim, as now.
- **Roles are granted per Incident**: Investigator, Reviewer, Blue-team operator, Agent, Read-only stakeholder. A Role Grant on an Incident applies to all its sub-incidents. A Principal may hold several Roles on one Incident. Role Grants are audited Records.
- **Capabilities come from Roles through a fixed matrix in code** (for example `evidence.register`, `assertion.propose`, `assertion.review`, `evidence.read_restricted`). Access attributes on controllers check a capability against the Incident the request touches. No admin-editable matrix in the MVP.
- **Agents are their own Principal kind.** An Administrator creates them; they never sign in through a browser or the allowlist. They authenticate with scoped, revocable Passport tokens and get access only through Role Grants.
- **Review.** Only a Principal with the Reviewer Role on the Incident can accept, dispute, refute or supersede an Assertion. People may review their own Assertions; Agents never hold Reviewer, and no Administrator override exists (an Administrator grants themselves Reviewer, which is audited).
- **MFA for people is the identity provider's job.** imladris does not run its own second factor; where the provider sends `amr`/`acr`, sign-in can require them.

**Worked example.** Priya is an Investigator on `INC-1` (the master incident), so she can work on its sub-incidents `INC-2`, `INC-3` and `INC-4`. Agent `triage-bot` has the Agent Role on `INC-3` only: it may submit Observations and propose Assertions there, gets 403 on `INC-2`, and can never review. Sam is a Reviewer on `INC-1` and can accept Priya's Assertions and their own; `triage-bot`'s proposals wait for Sam.

## Consequences
- Self-review by people is allowed, so the review history, not the accepted state alone, shows whether a second person looked. Agents' work always needs a person.
- Every incident-bound endpoint must resolve its Incident before authorisation; lists filter by the caller's Role Grants.
- Making the matrix editable later means adding a table; the capability names stay the same.
- An installation without MFA at the identity provider has no MFA; deployment docs must say so.

## Supersedes
ADR 0025, partially (Admin is no longer the only distinction between Principals)
