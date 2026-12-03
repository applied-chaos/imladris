from collections.abc import Callable
from dataclasses import dataclass
from typing import Annotated

import sqlalchemy as sa
from fastapi import Depends, HTTPException, Path, Request, status
from sqlalchemy.orm import Session

from imladris.server.auth import (
    CurrentPrincipal,
    DbSession,
    Principal,
    PrincipalKind,
    TokenScope,
    agent_grant,
)
from imladris.server.features.agents.models import AgentTokenIncident
from imladris.server.features.incidents.models import Incident, IncidentStatus, Membership, Role


@dataclass(frozen=True)
class IncidentAccess:
    incident: Incident
    principal: Principal
    role: Role


def lock_incident(session: Session, incident: Incident) -> None:
    """Serialise changes to one Incident across requests, then reload it under the lock."""
    session.execute(sa.select(Incident.id).where(Incident.id == incident.id).with_for_update())
    session.refresh(incident)


def active_membership(
    session: Session, incident: Incident, principal: Principal
) -> Membership | None:
    return session.scalar(
        sa.select(Membership).where(
            Membership.incident_id == incident.id,
            Membership.principal_id == principal.id,
            Membership.deleted_at.is_(None),
        )
    )


def agent_role(
    session: Session,
    request: Request,
    incident: Incident,
    scope: TokenScope = TokenScope.PROPOSE,
) -> Role | None:
    """An Agent acts only in the Incidents its token names, never above Analyst, and only at
    Analyst when its token carries the scope the endpoint needs (`propose` unless it says)."""
    grant = agent_grant(request)
    if grant is None or not session.scalar(
        sa.select(AgentTokenIncident.id).where(
            AgentTokenIncident.token_id == grant.token_id,
            AgentTokenIncident.incident_id == incident.id,
            AgentTokenIncident.deleted_at.is_(None),
        )
    ):
        return None
    return Role.ANALYST if scope in grant.scopes else Role.VIEWER


def require_role(
    minimum: Role, *, even_if_closed: bool = False, token_scope: TokenScope = TokenScope.PROPOSE
) -> Callable[..., IncidentAccess]:
    """Dependency: the caller must be a member of the Incident with at least `minimum`.

    Non-members, Admins included, get 404 so an Incident's existence is not disclosed.
    A closed Incident is read-only: Analyst and Lead endpoints answer 409 unless `even_if_closed`
    (only Incident Status uses that, so a Lead can reopen).
    """

    def dependency(
        request: Request,
        session: DbSession,
        principal: CurrentPrincipal,
        incident_code: Annotated[str, Path(pattern=r"^INC-\d+$")],
    ) -> IncidentAccess:
        incident = session.scalar(
            sa.select(Incident).where(Incident.code == incident_code, Incident.deleted_at.is_(None))
        )
        role: Role | None = None
        if incident is not None:
            if principal.kind is PrincipalKind.AGENT:
                role = agent_role(session, request, incident, token_scope)
            else:
                membership = active_membership(session, incident, principal)
                role = membership.role if membership else None
        if incident is None or role is None:
            raise HTTPException(status.HTTP_404_NOT_FOUND, "Incident not found")
        if not role.at_least(minimum):
            if principal.kind is PrincipalKind.AGENT and token_scope is not TokenScope.PROPOSE:
                raise HTTPException(
                    status.HTTP_403_FORBIDDEN, f"The token needs the {token_scope} scope"
                )
            raise HTTPException(status.HTTP_403_FORBIDDEN, f"Requires the {minimum} role")
        if (
            minimum.at_least(Role.ANALYST)
            and incident.status is IncidentStatus.CLOSED
            and not even_if_closed
        ):
            raise HTTPException(
                status.HTTP_409_CONFLICT,
                "The Incident is closed and read-only. A Lead can reopen it.",
            )
        return IncidentAccess(incident, principal, role)

    return dependency


AsViewer = Annotated[IncidentAccess, Depends(require_role(Role.VIEWER))]
AsAnalyst = Annotated[IncidentAccess, Depends(require_role(Role.ANALYST))]
AsLead = Annotated[IncidentAccess, Depends(require_role(Role.LEAD))]
AsImporter = Annotated[
    IncidentAccess, Depends(require_role(Role.ANALYST, token_scope=TokenScope.IMPORT))
]
LeadEvenIfClosed = Annotated[IncidentAccess, Depends(require_role(Role.LEAD, even_if_closed=True))]
