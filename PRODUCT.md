# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Stack

Laravel (PHP 8.5) server on PostgreSQL with an Inertia + Vue web UI (ADR 0012, ADR 0013); a separate JSON API serves the Python CLI. All assets self-hosted: no CDNs, external fonts or third-party calls.

## Product Purpose

An agent-native, collaborative platform for humans and AI agents to reconstruct security incidents from historical evidence: immutable evidence, revisable and reviewed knowledge, timelines and reports as projections. Not a SIEM. The full requirements, with the ADRs that settled them, are in [docs/prd.md](docs/prd.md); vocabulary is in [GLOSSARY.md](GLOSSARY.md).

## Brand Commitments

Product name: imladris (lower case). No logo or other assets yet.

## Accessibility & Inclusion

- WCAG 2.2 AA is a hard requirement.
- Dark theme is required for low-light use; light theme for daytime and print.
- States never rely on colour alone.
