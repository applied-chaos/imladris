# Decision: Inertia and Vue for the web UI, with a separate JSON API for the CLI and Agents

Status: accepted
Date: 2026-12-04

## Context
ADR 0007 chose a React SPA over a JSON API. With the server moving to Laravel (ADR 0012), Inertia removes the client router, data-fetching layer and token handling. The UI is being redesigned, so little React work would carry over. The CLI and Agents still need a stable, published API.

## Decision
- The web UI is Vue with TypeScript (strict), served through Inertia from Laravel controllers. Biome and Vitest form its quality gate.
- The CLI, Agents and Import Bundles use versioned `/api/*` JSON controllers. Inertia controllers and API controllers call the same Actions; neither holds domain logic.
- Request and response shapes are `spatie/laravel-data` DTOs. TypeScript types are generated from them (`typescript-transformer`), routes via Wayfinder, and `openapi.json` via Scramble, so one schema drives PHP, Vue and the published API.
- All assets stay self-hosted; no CDNs or external fonts.

## Consequences
- Two HTTP surfaces to keep in step, mitigated by shared Actions and generated types.
- The current React code is discarded; WCAG 2.2 AA and both themes are re-proven on the new UI.

## Supersedes
0007
