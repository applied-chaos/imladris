import enum
import hashlib
import json
import secrets
import uuid
from collections.abc import Iterable
from dataclasses import dataclass
from datetime import datetime
from functools import cached_property
from typing import Annotated, Any

import httpx
import jwt
import sqlalchemy as sa
from fastapi import Depends, HTTPException, Request, status
from fastapi.security import HTTPAuthorizationCredentials, HTTPBearer
from sqlalchemy.dialects.postgresql import ARRAY
from sqlalchemy.dialects.postgresql import insert as pg_insert
from sqlalchemy.orm import Mapped, Session, mapped_column

from imladris.server.audit import Audited, Record, set_author, utcnow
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


class TokenScope(enum.StrEnum):
    READ = "read"
    PROPOSE = "propose"
    IMPORT = "import"


AGENT_CREDENTIAL_PREFIX = "imt_"
MAX_TOKEN_DAYS = 90


class AgentToken(Base, Record):
    """A bearer token a human issued to an Agent. Revoking is a soft delete."""

    __tablename__ = "agent_token"

    id: Mapped[uuid.UUID] = uuid_pk()
    principal_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("principal.id"))
    token_hash: Mapped[str] = mapped_column(unique=True)
    scopes: Mapped[list[str]] = mapped_column(ARRAY(sa.Text))
    expires_at: Mapped[datetime]


class AgentTokenUse(Base):
    """Last use per token, outside the audit log so every request need not write an entry."""

    __tablename__ = "agent_token_use"

    token_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("agent_token.id"), primary_key=True)
    used_at: Mapped[datetime]


def new_token() -> tuple[str, str]:
    """A fresh bearer token and the hash that is stored in its place."""
    token = AGENT_CREDENTIAL_PREFIX + secrets.token_urlsafe(32)
    return token, hash_token(token)


def hash_token(token: str) -> str:
    return hashlib.sha256(token.encode()).hexdigest()


@dataclass(frozen=True)
class AgentGrant:
    """What the bearer token behind this request allows; absent for humans."""

    token_id: uuid.UUID
    scopes: frozenset[TokenScope]


@dataclass(frozen=True)
class Claims:
    issuer: str
    subject: str
    username: str
    display_name: str
    is_admin: bool


class OidcVerifier:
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


def usernames(session: Session, ids: Iterable[uuid.UUID]) -> dict[uuid.UUID, str]:
    wanted = set(ids)
    if not wanted:
        return {}
    rows = session.execute(
        sa.select(Principal.id, Principal.username).where(Principal.id.in_(wanted))
    )
    return {pid: name for pid, name in rows}


def ensure_principal(session: Session, principal: Principal) -> Principal:
    """Insert `principal`, or return the one that already has its username (safe under races)."""
    lookup = sa.select(Principal).where(Principal.username == principal.username)
    existing = session.scalar(lookup)
    if existing is not None:
        return existing
    try:
        with session.begin_nested():
            session.add(principal)
            session.flush()
    except sa.exc.IntegrityError:
        return session.scalar(lookup) or principal
    return principal


def _username_taken(username: str) -> HTTPException:
    return HTTPException(
        status.HTTP_409_CONFLICT, f"The username {username} already belongs to another account"
    )


def _sync_principal(session: Session, claims: Claims) -> Principal:
    lookup = sa.select(Principal).where(
        Principal.issuer == claims.issuer, Principal.subject == claims.subject
    )
    principal = session.scalar(lookup)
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
        set_author(session, principal.id)
        try:
            with session.begin_nested():
                session.add(principal)
                session.flush()
        except sa.exc.IntegrityError as exc:
            principal = session.scalar(lookup)
            if principal is None:
                raise _username_taken(claims.username) from exc
    set_author(session, principal.id)
    principal.username = claims.username
    principal.display_name = claims.display_name
    principal.is_admin = claims.is_admin
    if session.new or session.dirty:
        try:
            session.commit()
        except sa.exc.IntegrityError as exc:
            session.rollback()
            raise _username_taken(claims.username) from exc
    return principal


_bearer = HTTPBearer(auto_error=False)


def _agent_principal(
    request: Request, session: Session, token: str, unauthorised: HTTPException
) -> Principal:
    found = session.execute(
        sa.select(AgentToken, Principal)
        .join(Principal, Principal.id == AgentToken.principal_id)
        .where(AgentToken.token_hash == hash_token(token), AgentToken.deleted_at.is_(None))
    ).first()
    if found is None or found[0].expires_at <= utcnow():
        raise unauthorised
    agent_token, principal = found
    set_author(session, principal.id)
    session.execute(
        pg_insert(AgentTokenUse)
        .values(token_id=agent_token.id, used_at=utcnow())
        .on_conflict_do_update(index_elements=["token_id"], set_={"used_at": utcnow()})
    )
    session.commit()
    request.state.agent_grant = AgentGrant(
        agent_token.id, frozenset(TokenScope(s) for s in agent_token.scopes)
    )
    return principal


def agent_grant(request: Request) -> AgentGrant | None:
    grant: AgentGrant | None = getattr(request.state, "agent_grant", None)
    return grant


def current_principal(
    request: Request,
    session: Annotated[Session, Depends(get_session)],
    credentials: Annotated[HTTPAuthorizationCredentials | None, Depends(_bearer)],
) -> Principal:
    unauthorised = HTTPException(
        status.HTTP_401_UNAUTHORIZED,
        "Sign in required",
        headers={"WWW-Authenticate": "Bearer"},
    )
    if credentials is None:
        raise unauthorised
    if credentials.credentials.startswith(AGENT_CREDENTIAL_PREFIX):
        return _agent_principal(request, session, credentials.credentials, unauthorised)
    verifier: OidcVerifier = request.app.state.verifier
    try:
        claims = verifier.verify(credentials.credentials)
    except jwt.PyJWTError as exc:
        raise unauthorised from exc
    return _sync_principal(session, claims)


CurrentPrincipal = Annotated[Principal, Depends(current_principal)]
DbSession = Annotated[Session, Depends(get_session)]
