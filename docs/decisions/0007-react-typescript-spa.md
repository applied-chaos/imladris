# Decision: React/TypeScript single-page app for the web UI

Status: superseded by 0013
Date: 2026-12-03

## Context
ADR 0004 fixes the server and CLI as Python, but not the web UI. The v1 screens include a Relationship graph explorer, a filterable Timeline and a review queue used for hours at a stretch, which need rich client-side interaction. Deployments may be air-gapped.

## Decision
The web UI is a React/TypeScript single-page app that talks only to the FastAPI API. All assets (fonts, icons, libraries) are bundled and self-hosted; the UI makes no third-party calls.

## Consequences
- A second toolchain (Node, TypeScript) is needed to build the UI, though not to run it.
- The UI holds no privileges the API does not enforce; the API stays the single contract for the UI, CLI and Agents.
- Mockups for issue #2 are static HTML that mirror the planned components.

## Supersedes
None
