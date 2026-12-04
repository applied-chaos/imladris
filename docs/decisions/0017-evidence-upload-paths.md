# Decision: Evidence uploads inline below a threshold, direct to S3 above it

Status: accepted
Date: 2026-12-04

## Context
Evidence ranges from screenshots to disk images and PCAPs. Streaming multi-gigabyte files through Octane workers, which hold the app in memory and default to a 32 MB upload limit, wastes workers and risks timeouts.

## Decision
- Below a configurable threshold (default 64 MB) the file goes through the app, is hashed inline and is registered at once.
- Above it, the client gets a presigned multipart S3 upload. The Evidence stays pending, cannot be cited, until a Horizon job verifies its SHA-256 and records custody.
- Clients ask the server which path to use; the threshold lives in one setting. PHP upload limits are set slightly above it.
- Both paths end in the same state: registered Evidence with a verified hash and a custody entry.

## Consequences
- Evidence gains a pending state that the UI and API must show.
- Local development needs an S3-compatible store such as MinIO.

## Supersedes
None
