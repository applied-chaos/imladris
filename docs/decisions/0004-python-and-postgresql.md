# Decision: Python and PostgreSQL for the server and CLI

Status: superseded by 0012
Date: 2026-12-03

## Context
The data is a graph of Observations, Relationships and Citations per Incident, which suggests a graph database. Go would give a single static CLI binary for field use. Most forensic parsers (EVTX, PCAP, memory, plaso) exist in Python, and the audit and immutability rules need strong transactional guarantees.

## Decision
The API server and CLI are written in Python (FastAPI, Pydantic). PostgreSQL is the only database: JSONB for per-type attributes, recursive CTEs for Relationship and Citation chains, `tstzrange` for time-bound Relationships, and row-level security available for the Incident boundary.

## Consequences
- Per-Incident graphs are expected to stay small enough for recursive queries; a graph store is not needed.
- Parsers that produce Import Bundles can reuse the Python forensic ecosystem directly.
- The CLI is not a single static binary; distribution is via a Python package or container image.

## Supersedes
None
