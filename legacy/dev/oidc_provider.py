"""Development-only OIDC provider. Never deploy it: anyone can sign in as anyone.

Run: uv run uvicorn --app-dir dev oidc_provider:app --port 9000
Then point the API at it with IMLADRIS_OIDC_ISSUER=http://127.0.0.1:9000.
"""

import base64
import hashlib
import html
import json
import secrets
import time
from typing import Annotated, Any
from urllib.parse import urlencode

import jwt
from cryptography.hazmat.primitives.asymmetric import rsa
from fastapi import FastAPI, Form, HTTPException, Request
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import HTMLResponse, RedirectResponse
from jwt.algorithms import RSAAlgorithm

AUDIENCE = "imladris"
ADMIN_GROUP = "imladris-admins"

app = FastAPI(title="imladris dev OIDC provider")
app.add_middleware(CORSMiddleware, allow_origins=["*"], allow_methods=["*"], allow_headers=["*"])
_key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
_codes: dict[str, dict[str, Any]] = {}


def _issuer(request: Request) -> str:
    return str(request.base_url).rstrip("/")


def _token(
    issuer: str, username: str, admin: bool, nonce: str | None = None, audience: str = AUDIENCE
) -> str:
    now = int(time.time())
    claims: dict[str, Any] = {
        "iss": issuer,
        "aud": audience,
        "azp": "imladris-web",
        "sub": f"dev-{username}",
        "preferred_username": username,
        "name": username,
        "groups": [ADMIN_GROUP] if admin else [],
        "iat": now,
        "exp": now + 8 * 3600,
    }
    if nonce:
        claims["nonce"] = nonce
    return jwt.encode(claims, _key, algorithm="RS256", headers={"kid": "dev"})


@app.get("/.well-known/openid-configuration")
def discovery(request: Request) -> dict[str, Any]:
    issuer = _issuer(request)
    return {
        "issuer": issuer,
        "authorization_endpoint": f"{issuer}/authorize",
        "token_endpoint": f"{issuer}/token",
        "jwks_uri": f"{issuer}/jwks",
        "end_session_endpoint": f"{issuer}/logout",
        "response_types_supported": ["code"],
        "subject_types_supported": ["public"],
        "id_token_signing_alg_values_supported": ["RS256"],
        "code_challenge_methods_supported": ["S256"],
    }


@app.get("/jwks")
def jwks() -> dict[str, Any]:
    jwk = json.loads(RSAAlgorithm.to_jwk(_key.public_key()))
    jwk.update(kid="dev", use="sig", alg="RS256")
    return {"keys": [jwk]}


@app.get("/authorize", response_class=HTMLResponse)
def authorize(request: Request) -> str:
    hidden = "".join(
        f'<input type="hidden" name="{html.escape(k)}" value="{html.escape(v)}">'
        for k, v in request.query_params.items()
    )
    return f"""<!DOCTYPE html><title>Dev sign-in</title>
<form method="post" style="font-family:sans-serif;max-width:20rem;margin:4rem auto">
<h1>Dev sign-in</h1><p>Development only. Any username is accepted.</p>
<label>Username <input name="username" autofocus required></label><br><br>
<label><input type="checkbox" name="admin" value="1"> Admin</label><br><br>
{hidden}<button>Sign in</button></form>"""


@app.post("/authorize")
def approve(
    username: Annotated[str, Form()],
    client_id: Annotated[str, Form()],
    redirect_uri: Annotated[str, Form()],
    code_challenge: Annotated[str, Form()],
    state: Annotated[str, Form()] = "",
    nonce: Annotated[str | None, Form()] = None,
    admin: Annotated[str | None, Form()] = None,
) -> RedirectResponse:
    code = secrets.token_urlsafe(24)
    _codes[code] = {
        "username": username.strip(),
        "admin": admin == "1",
        "challenge": code_challenge,
        "nonce": nonce,
        "redirect_uri": redirect_uri,
        "client_id": client_id,
    }
    return RedirectResponse(f"{redirect_uri}?{urlencode({'code': code, 'state': state})}", 303)


@app.post("/token")
def token(
    request: Request,
    code: Annotated[str, Form()],
    code_verifier: Annotated[str, Form()],
    redirect_uri: Annotated[str, Form()],
) -> dict[str, Any]:
    grant = _codes.pop(code, None)
    digest = base64.urlsafe_b64encode(hashlib.sha256(code_verifier.encode()).digest())
    if (
        grant is None
        or grant["redirect_uri"] != redirect_uri
        or digest.rstrip(b"=").decode() != grant["challenge"]
    ):
        raise HTTPException(400, {"error": "invalid_grant"})
    issuer = _issuer(request)
    access = _token(issuer, grant["username"], grant["admin"])
    identity = _token(issuer, grant["username"], grant["admin"], grant["nonce"], grant["client_id"])
    return {
        "access_token": access,
        "id_token": identity,
        "token_type": "Bearer",
        "expires_in": 28800,
    }


@app.get("/dev-token")
def dev_token(request: Request, username: str, admin: bool = False) -> dict[str, str]:
    """Mint an access token for the CLI, e.g. `imladris auth login --token <access_token>`."""
    return {"access_token": _token(_issuer(request), username, admin)}


@app.get("/logout")
def logout(post_logout_redirect_uri: str = "/") -> RedirectResponse:
    return RedirectResponse(post_logout_redirect_uri)
