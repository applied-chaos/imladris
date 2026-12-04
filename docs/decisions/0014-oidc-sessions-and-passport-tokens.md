# Decision: OIDC browser sessions; Passport tokens for the CLI and Agents

Status: accepted (sign-in partly superseded by 0025)
Date: 2026-12-04

## Context
The Python server only verified bearer JWTs from an identity provider, and the web app held tokens in the browser. The identity provider we expect to use offers OIDC/OAuth2 login but will not issue API tokens for our CLI. Live updates need authenticated connections that a browser can open without custom headers.

## Decision
- Browser login uses Socialite with a generic OIDC provider (authorisation code flow, confidential client). The result is a Laravel session in Valkey with an `HttpOnly`, `Secure`, `SameSite=Lax` cookie and Laravel's CSRF protection. No tokens reach the browser.
- Sessions expire after 12 hours idle and 24 hours absolute. The server keeps the refresh token and re-reads group membership (including the Admin group) every 15 minutes.
- The CLI logs in with the Passport device authorisation grant: `imladris login` shows a code that a logged-in user approves. Tokens are short-lived with refresh tokens, and revocable per device.
- Agent tokens are Passport tokens issued through an imladris Agent grant: bound to one Incident, issued by a human, with expiry and usage recorded. Agents still cannot review (ADR 0003).
- Cookie-authenticated requests are CSRF-checked; bearer requests are not.

## Consequences
- imladris becomes the OAuth2 authorisation server for its own API; humans and Agents share one token store and one revocation path.
- Removing someone from the Admin group takes effect within 15 minutes, not at session expiry.
- The identity provider needs only standard OIDC login.

## Supersedes
None
