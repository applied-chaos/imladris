# Decision: Websockets share the app hostname; the browser's Reverb address comes from APP_URL

Status: accepted
Date: 2026-12-05

## Context
ADR 0016 put live updates on Reverb but left the browser's address open, and the deployment grew `REVERB_PUBLIC_HOST`, `REVERB_PUBLIC_PORT`, `REVERB_PUBLIC_SCHEME` and a published Reverb port (`REVERB_PUBLISH_PORT`, 8081). Every deployment then needed a second public hostname (`ws.…`), a second certificate and a second reverse-proxy route, and a mismatch between those settings and the real proxy broke live updates silently. The musicparty project solved the same problem by serving websockets from the app hostname (its ADR 0004).

## Decision
- The `web` image target carries an entrypoint hook, `docker/hooks/05-reverb-proxy`. It adds a Caddy matcher to the FrankenPHP server: requests with `Connection: Upgrade` and `Upgrade: websocket` are reverse-proxied to the Reverb service (`reverb:8080`, overridable with `REVERB_UPSTREAM_HOST` and `REVERB_UPSTREAM_PORT`); every other request goes to Laravel unchanged.
- The browser's Echo connection takes scheme, host and port from `APP_URL` (`ReverbClientData::fromConfig()`, the shared `reverb` Inertia prop): `https` on 443 gives `wss` and 443; `http` on a port gives `ws` and that port. The Reverb app key still comes from `REVERB_APP_KEY`; the secret never reaches the browser.
- Server-side publishing is unchanged: the app and Horizon use `REVERB_HOST`, `REVERB_PORT` and `REVERB_SCHEME` on the internal network.
- The Reverb port is no longer published in either compose file, and `REVERB_PUBLIC_*`, `REVERB_PUBLISH_PORT` and `broadcasting.connections.reverb.public` are removed. The operator's reverse proxy serves the app hostname (and S3 for presigned uploads) and passes websocket upgrades.

## Consequences
- One hostname and certificate for the app and its websockets; a deployment has two public names (app and S3) instead of three.
- Websocket traffic passes through the web container, which is fine at this scale. Restarting `web` drops connections; clients reconnect and backfill from the audit log as ADR 0016 requires.
- `APP_URL` must be the address browsers use. A deployment that fronted Reverb on its own hostname must drop the old settings and route the app hostname instead.
- Installations that run only the `cli` image for Reverb still need the `web` image on the hostname; a non-container web server must add the equivalent upgrade route itself.
- This changes how ADR 0016's browser clients find Reverb; the audit-fed broadcasts, channels and catch-up in ADR 0016 are unchanged and 0016 is not edited.

## Supersedes
None (changes the browser address part of 0016 only)
