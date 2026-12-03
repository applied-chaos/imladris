# Container image

`ghcr.io/applied-chaos/imladris` (linux/amd64 and linux/arm64) runs the API and the web UI on port 8000. It runs as the non-root user `imladris`. Tags: `X.Y.Z[-rc.N]`, `X.Y` (non-pre-release), `develop`, `main`, `sha-<short>`; `latest` only for non-pre-release versions.

```sh
docker run --rm -e ... ghcr.io/applied-chaos/imladris imladris-server migrate   # apply migrations (idempotent)
docker run -d -p 8000:8000 -e ... -v imladris-evidence:/var/lib/imladris/evidence ghcr.io/applied-chaos/imladris
```

Other commands: `imladris-server load-reference FILE` (STIX bundle) and `imladris-server serve`. The healthcheck polls `/healthz`, which returns 200 `{"status": "ok"}` when the database answers and 503 `{"status": "unavailable"}` when it does not.

| Variable | Required | Meaning |
| --- | --- | --- |
| `IMLADRIS_DATABASE_URL` | yes | SQLAlchemy URL, `postgresql+psycopg://user:pw@host/db` (PostgreSQL 17) |
| `IMLADRIS_OIDC_ISSUER` | yes | OIDC issuer; tokens must carry this `iss` |
| `IMLADRIS_OIDC_AUDIENCE` | yes | Required `aud` of access tokens |
| `IMLADRIS_OIDC_CLIENT_ID` | yes | Public client id for the web UI and CLI |
| `IMLADRIS_OIDC_JWKS` | no | Static JWKS JSON; default is discovery from the issuer |
| `IMLADRIS_OIDC_USERNAME_CLAIM` / `_GROUPS_CLAIM` | no | Defaults `preferred_username` / `groups` |
| `IMLADRIS_OIDC_ADMIN_GROUP` | no | Admin group, default `imladris-admins` |
| `IMLADRIS_BLOB_STORE_URL` | no | `file:<dir>` or `s3://<bucket>[/<prefix>]`; image default `file:/var/lib/imladris/evidence` |
| `IMLADRIS_BLOB_STORE_S3_ENDPOINT` | no | Endpoint for S3-compatible stores |
| `IMLADRIS_WEB_DIR` | no | Built web UI; set to `/app/web` in the image, unset serves the API only |

`dev/oidc_provider.py` is not in the image.
