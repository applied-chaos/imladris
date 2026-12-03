import json
import time
from typing import Any

import jwt
from cryptography.hazmat.primitives.asymmetric import rsa
from fastapi.testclient import TestClient
from jwt.algorithms import RSAAlgorithm

ISSUER = "https://idp.test"
AUDIENCE = "imladris"
ADMIN_GROUP = "imladris-admins"


class Idp:
    """Stand-in OIDC provider: signs access tokens and publishes its JWKS."""

    def __init__(self) -> None:
        self._key = rsa.generate_private_key(public_exponent=65537, key_size=2048)
        jwk: dict[str, Any] = json.loads(RSAAlgorithm.to_jwk(self._key.public_key()))
        jwk.update(kid="test", use="sig", alg="RS256")
        self.jwks = json.dumps({"keys": [jwk]})

    def token(
        self,
        username: str,
        *,
        groups: list[str] | None = None,
        subject: str | None = None,
        issuer: str = ISSUER,
        audience: str = AUDIENCE,
        expires_in: int = 300,
    ) -> str:
        now = int(time.time())
        claims = {
            "iss": issuer,
            "aud": audience,
            "sub": subject or f"sub-{username}",
            "preferred_username": username,
            "name": username,
            "groups": groups or [],
            "iat": now,
            "exp": now + expires_in,
        }
        return jwt.encode(claims, self._key, algorithm="RS256", headers={"kid": "test"})


class Api:
    """HTTP client for the API that acts as a named, signed-in human."""

    def __init__(self, client: TestClient, idp: Idp) -> None:
        self.client = client
        self.idp = idp

    def as_(self, username: str, *, admin: bool = False, subject: str | None = None) -> TestClient:
        groups = [ADMIN_GROUP] if admin else []
        token = self.idp.token(username, groups=groups, subject=subject)
        self.client.headers["Authorization"] = f"Bearer {token}"
        return self.client

    def sign_in(self, *usernames: str) -> None:
        for name in usernames:
            assert self.as_(name).get("/api/me").status_code == 200
