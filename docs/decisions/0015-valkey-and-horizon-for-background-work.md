# Decision: Valkey for sessions, cache and queues; Horizon for anything not near-instant

Status: accepted
Date: 2026-12-04

## Context
Exports (PDF, STIX), validating large Import Bundles, retention sweeps, Purge, hash checks of large uploads and live-update fan-out can take seconds to minutes. Running them inside Octane request workers ties up workers that hold a booted app in memory.

## Decision
- Valkey is the store for sessions, cache and queues. Any Valkey (or Redis-compatible) server works; ElastiCache is the reference.
- Any processing that is not near-instant runs as a queued job under Horizon, in the `cli` image. Requests return a job reference and the UI follows it through live updates.
- Jobs are idempotent: a retried or duplicated job converges to the same state.

## Consequences
- Valkey is a required dependency; losing it logs everyone out and pauses queued work, but loses no case data, which lives only in PostgreSQL.
- Export and Import endpoints become asynchronous; the API documents the job resource.

## Supersedes
None
