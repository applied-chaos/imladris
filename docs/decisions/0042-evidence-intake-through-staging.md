# Decision: Evidence intake through presigned staging and content-addressed originals

Status: accepted
Date: 2026-12-09

## Context
FR-01 requires uploading or registering evidence, computing SHA-256, recording acquisition provenance and verifying stored bytes; duplicate bytes may share storage but keep separate acquisitions. Forensic images and log archives can be many gigabytes. Streaming them through Octane workers ties up the web tier and makes failures hard to resume.

## Decision
1. The client registers an acquisition (an Evidence Item): source, original path, collector, acquisition time, claimed SHA-256 and size.
2. The server returns presigned multipart upload URLs to a **staging** prefix that only the uploader's URLs can write and nobody can read through the app.
3. On completion, a Horizon job streams the staged object, computes SHA-256 and size, and compares them with the claim. On a match it copies the bytes to the **originals** prefix at `originals/sha256/<digest>` (the Evidence Object) unless that key already exists, links the Evidence Item to it, and deletes the staged object. On a mismatch the Evidence Item is marked failed with both digests, and the staged object is kept for inspection.
4. Objects already in S3 can be registered by URI; the same job reads, verifies and copies them.
5. Derived artefacts (extracted, decompressed, redacted) live under a separate **derived** prefix with their own permissions and record the Evidence Object they came from.
6. The app never overwrites anything under originals and deletes bytes only through an Administrator's Purge (ADR 0048). S3 versioning is on; Object Lock waits for legal review of retention (and would then constrain Purge).

Dev uses SeaweedFS (compose); production uses Amazon S3 with an IAM instance role.

**Worked example.** An investigator registers `web-03-auth.log.gz` (claimed `9f2c…`, 1.2 GB) as `EVD-42`, and the CLI uploads it in 64 MB parts. The job finds `9f2c…` and stores `originals/sha256/9f2c…`. A week later an agent registers the same file from a different backup as `EVD-57`; the job finds the key already present, so `EVD-57` gets its own provenance and shares the same bytes.

## Consequences
- Uploads never pass through PHP; the CLI must do multipart and resume.
- The job is idempotent by digest, so retries and crashes are safe.
- A digest match proves the bytes are unchanged since acquisition, not that the source is authentic.

## Supersedes
None
