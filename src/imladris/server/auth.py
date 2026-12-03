import enum
import json
import uuid
from dataclasses import dataclass
from datetime import datetime
from functools import cached_property
from typing import Annotated, Any

import httpx
import jwt
import sqlalchemy as sa
from fastapi import Depends, HTTPException, Request, status
from fastapi.security import HTTPAuthorizationCredentials, HTTPBearer
from sqlalchemy.orm import Mapped, Session, mapped_column

from imladris.server.audit import Audited, set_author, utcnow
from imladris.server.config import Settings
from imladris.server.db import Base, get_session, text_enum, uuid_pk


class PrincipalKind(enum.StrEnum):
    HUMAN = "human"
    AGENT = "agent"


class Principal(Base, Audited):
    """An authenticated human or Agent: the Author of changes."""

    __tablename__ = "principal"

    id: Mapped[uuid.UUID] = uuid_pk()
    kind: Mapped[PrincipalKind] = mapped_column(text_enum(PrincipalKind))
    issuer: Mapped[str | None]
    subject: Mapped[str | None]
    username: Mapped[str] = mapped_column(unique=True)
    display_name: Mapped[str]
    is_admin: Mapped[bool] = mapped_column(default=False)
    created_at: Mapped[datetime] = mapped_column(default=utcnow)


@dataclass(frozen=True)
class Claims:
    issuer: str
    subject: str
    username: str
    display_name: str
    is_admin: bool


class OidcVerifier:
    """Verifies OIDC access tokens (JWTs) against the issuer's signing keys."""

    def __init__(self, settings: Settings) -> None:
        self._settings = settings

    @cached_property
    def _jwks(self) -> jwt.PyJWKSet | jwt.PyJWKClient:
        if self._settings.oidc_jwks:
            return jwt.PyJWKSet.from_dict(json.loads(self._settings.oidc_jwks))
        discovery = httpx.get(
            self._settings.oidc_issuer.rstrip("/") + "/.well-known/openid-configuration",
            timeout=10,
        )
        discovery.raise_for_status()
        return jwt.PyJWKClient(discovery.json()["jwks_uri"], cache_keys=True)

    def _signing_key(self, token: str) -> jwt.PyJWK:
        if isinstance(self._jwks, jwt.PyJWKClient):
            return self._jwks.get_signing_key_from_jwt(token)
        kid = jwt.get_unverified_header(token).get("kid")
        for key in self._jwks.keys:
            if kid is None or key.key_id == kid:
                return key
        raise jwt.InvalidTokenError("Unknown signing key")

    def verify(self, token: str) -> Claims:
        s = self._settings
        payload: dict[str, Any] = jwt.decode(
            token,
            self._signing_key(token),
            algorithms=["RS256", "RS384", "RS512", "ES256", "ES384", "PS256"],
            audience=s.oidc_audience,
            issuer=s.oidc_issuer,
            options={"require": ["exp", "iss", "aud", "sub"]},
        )
        username = payload.get(s.oidc_username_claim)
        if not isinstance(username, str) or not username:
            raise jwt.InvalidTokenError(f"Token has no {s.oidc_username_claim} claim")
        groups = payload.get(s.oidc_groups_claim) or []
        return Claims(
            issuer=payload["iss"],
            subject=payload["sub"],
            username=username,
            display_name=str(payload.get("name") or username),
            is_admin=s.oidc_admin_group in groups,
        )


def _sync_principal(session: Session, claims: Claims) -> Principal:
    principal = session.scalar(
        sa.select(Principal).where(
            Principal.issuer == claims.issuer, Principal.subject == claims.subject
        )
    )
    if principal is None:
        principal = Principal(
            id=uuid.uuid4(),
            kind=PrincipalKind.HUMAN,
            issuer=claims.issuer,
            subject=claims.subject,
            username=claims.username,
            display_name=claims.display_name,
            is_admin=claims.is_admin,
        )
        session.add(principal)
    set_author(session, principal.id)
    principal.username = claims.username
    principal.display_name = claims.display_name
    principal.is_admin = claims.is_admin
    if session.new or session.dirty:
        session.commit()
    return principal


_bearer = HTTPBearer(auto_error=False)


def current_principal(
    request: Request,
    session: Annotated[Session, Depends(get_session)],
    credentials: Annotated[HTTPAuthorizationCredentials | None, Depends(_bearer)],
) -> Principal:
    """Authenticate the caller and make them the Author of this request's changes."""
    unauthorised = HTTPException(
        status.HTTP_401_UNAUTHORIZED,
        "Sign in required",
        headers={"WWW-Authenticate": "Bearer"},
    )
    if credentials is None:
        raise unauthorised
    verifier: OidcVerifier = request.app.state.verifier
    try:
        claims = verifier.verify(credentials.credentials)
    except jwt.PyJWTError as exc:
        raise unauthorised from exc
    return _sync_principal(session, claims)


CurrentPrincipal = Annotated[Principal, Depends(current_principal)]
DbSession = Annotated[Session, Depends(get_session)]
