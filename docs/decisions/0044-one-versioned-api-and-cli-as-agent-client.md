# Decision: One versioned API for the UI, CLI and Agents; the CLI is the reference agent client

Status: accepted
Date: 2026-12-09

## Context
FR-09 asks for authenticated, scoped, versioned REST with pagination, bulk ingestion, idempotency and structured errors. PRD §8 requires every view to enforce the same permissions. The alternative, a separate agent API, would duplicate validation and authorisation and let the two drift apart.

## Decision
- **One JSON API at `/api/v1`**, used by the Vue UI's JSON calls, the Python CLI and Agents. Today's `/api` routes (me, token, account, allowlist) move under it.
- **Every write carries `schema_version`** in its body. **`Idempotency-Key`** is required for Agent Principals and optional for people. The server stores (Principal, key, request hash, response): a repeat with the same hash returns the stored response; a different hash gets 409 `idempotency.conflict`.
- **Bulk endpoints return one result per item** (created, duplicate or error, with field errors) and are safe to retry.
- **IDs**: primary keys are UUIDv7; every record also has a per-type display reference (`INC-1`, `EVD-42`, `OBS-128`, `AST-7`) that the API accepts wherever it accepts an id.
- **The Python CLI is the reference agent client**: resumable evidence upload, bulk Observation import from a manifest, and the PRD §7 operations. `skills/imladris` teaches Agents to drive it. MCP (FR-16) comes later as a thin layer over the same API.

**Worked example.** An agent posts 500 Observations with `Idempotency-Key: run-812-batch-3` and the connection drops at item 410. It retries with the same key and body and gets the stored response: 500 per-item results, no duplicates. If it reused the key with a different body, it would get 409.

## Consequences
- The browser has no private endpoints; Inertia page props are for first render only.
- The CLI grows into a substantial client and needs contract tests for every operation.

## Supersedes
ADR 0013, partially (the JSON API is versioned at `/api/v1`)
