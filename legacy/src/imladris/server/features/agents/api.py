import uuid
from datetime import timedelta
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, Depends, HTTPException, Path, status
from sqlalchemy.orm import Session, aliased

from imladris.server.audit import utcnow
from imladris.server.auth import (
    MAX_TOKEN_DAYS,
    AgentToken,
    AgentTokenUse,
    DbSession,
    Principal,
    PrincipalKind,
    TokenScope,
    ensure_principal,
    new_token,
)
from imladris.server.features.agents.models import AgentTokenIncident
from imladris.server.features.agents.schemas import TokenIssue, TokenIssued, TokenOut
from imladris.server.features.incidents.access import (
    AsAnalyst,
    AsViewer,
    IncidentAccess,
    active_membership,
)
from imladris.server.features.incidents.models import Incident, Role

router = APIRouter(prefix="/incidents/{incident_code}/agent-tokens", tags=["agents"])


def as_issuer(access: AsAnalyst) -> IncidentAccess:
    if access.principal.kind is PrincipalKind.AGENT:
        raise HTTPException(status.HTTP_403_FORBIDDEN, "Agents cannot issue or revoke tokens")
    return access


AsIssuer = Annotated[IncidentAccess, Depends(as_issuer)]


def _views(session: Session, token_ids: list[uuid.UUID]) -> list[TokenOut]:
    issuer = aliased(Principal)
    rows = session.execute(
        sa.select(AgentToken, Principal.username, issuer.username, AgentTokenUse.used_at)
        .join(Principal, Principal.id == AgentToken.principal_id)
        .join(issuer, issuer.id == AgentToken.created_by)
        .outerjoin(AgentTokenUse, AgentTokenUse.token_id == AgentToken.id)
        .where(AgentToken.id.in_(token_ids))
        .order_by(AgentToken.created_at, AgentToken.id)
    ).all()
    codes: dict[uuid.UUID, list[str]] = {}
    for token_id, code in session.execute(
        sa.select(AgentTokenIncident.token_id, Incident.code)
        .join(Incident, Incident.id == AgentTokenIncident.incident_id)
        .where(AgentTokenIncident.token_id.in_(token_ids), AgentTokenIncident.deleted_at.is_(None))
        .order_by(Incident.code)
    ):
        codes.setdefault(token_id, []).append(code)
    now = utcnow()
    return [
        TokenOut(
            id=t.id,
            agent=agent,
            issued_by=by,
            issued_at=t.created_at,
            scopes=[TokenScope(s) for s in t.scopes],
            expires_at=t.expires_at,
            expired=t.expires_at <= now,
            last_used_at=used,
            incidents=codes.get(t.id, []),
        )
        for t, agent, by, used in rows
    ]


@router.get("")
def list_tokens(access: AsViewer, session: DbSession) -> list[TokenOut]:
    """Agent tokens that may act in this Incident, including expired ones; revoked ones are gone."""
    ids = list(
        session.scalars(
            sa.select(AgentTokenIncident.token_id)
            .join(AgentToken, AgentToken.id == AgentTokenIncident.token_id)
            .where(
                AgentTokenIncident.incident_id == access.incident.id,
                AgentTokenIncident.deleted_at.is_(None),
                AgentToken.deleted_at.is_(None),
            )
        )
    )
    return _views(session, ids)


def _agent_identity(session: Session, name: str) -> Principal:
    agent = ensure_principal(
        session,
        Principal(id=uuid.uuid4(), kind=PrincipalKind.AGENT, username=name, display_name=name),
    )
    if agent.kind is not PrincipalKind.AGENT:
        raise HTTPException(status.HTTP_409_CONFLICT, f"{name} belongs to a human")
    return agent


@router.post("", status_code=201)
def issue_token(body: TokenIssue, access: AsIssuer, session: DbSession) -> TokenIssued:
    """Issue a bearer token for an Agent. The token is returned once and cannot be read again.

    Any human Analyst or Lead may issue one, for Incidents where they are at least an Analyst."""
    now = utcnow()
    if body.expires_at <= now:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, "The token must expire in the future"
        )
    if body.expires_at > now + timedelta(days=MAX_TOKEN_DAYS):
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"Tokens last at most {MAX_TOKEN_DAYS} days"
        )
    incidents = [access.incident]
    for code in dict.fromkeys(body.incidents):
        if code == access.incident.code:
            continue
        other = session.scalar(
            sa.select(Incident).where(Incident.code == code, Incident.deleted_at.is_(None))
        )
        membership = active_membership(session, other, access.principal) if other else None
        if other is None or membership is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, f"Incident {code} not found")
        if not membership.role.at_least(Role.ANALYST):
            raise HTTPException(status.HTTP_403_FORBIDDEN, f"Requires the analyst role in {code}")
        incidents.append(other)
    agent = _agent_identity(session, body.agent)
    token, digest = new_token()
    scopes = [TokenScope.READ, *(s for s in dict.fromkeys(body.scopes) if s is not TokenScope.READ)]
    record = AgentToken(
        id=uuid.uuid4(),
        principal_id=agent.id,
        token_hash=digest,
        scopes=[s.value for s in scopes],
        expires_at=body.expires_at,
    )
    session.add(record)
    session.flush()
    for incident in incidents:
        session.add(AgentTokenIncident(token_id=record.id, incident_id=incident.id))
    session.commit()
    [view] = _views(session, [record.id])
    return TokenIssued(**view.model_dump(), token=token)


@router.delete("/{token_id}", status_code=204)
def revoke_token(
    token_id: Annotated[uuid.UUID, Path()], access: AsIssuer, session: DbSession
) -> None:
    """Withdraw the token from this Incident; when no Incident remains it is revoked outright.

    A Lead can withdraw any token; an Analyst only tokens they issued."""
    link = session.scalar(
        sa.select(AgentTokenIncident)
        .join(AgentToken, AgentToken.id == AgentTokenIncident.token_id)
        .where(
            AgentTokenIncident.token_id == token_id,
            AgentTokenIncident.incident_id == access.incident.id,
            AgentTokenIncident.deleted_at.is_(None),
            AgentToken.deleted_at.is_(None),
        )
    )
    if link is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Token not found")
    if access.role is not Role.LEAD and session.get_one(AgentToken, token_id).created_by != (
        access.principal.id
    ):
        raise HTTPException(
            status.HTTP_403_FORBIDDEN, "Only a Lead or the issuer can revoke this token"
        )
    link.soft_delete()
    session.flush()
    remaining = session.scalar(
        sa.select(sa.func.count())
        .select_from(AgentTokenIncident)
        .where(AgentTokenIncident.token_id == token_id, AgentTokenIncident.deleted_at.is_(None))
    )
    if not remaining:
        session.get_one(AgentToken, token_id).soft_delete()
    session.commit()
