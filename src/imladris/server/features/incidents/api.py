import uuid
from collections.abc import Collection
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Query, Response, status
from sqlalchemy.orm import Session, aliased

from imladris.server.audit import AuditEntry
from imladris.server.auth import CurrentPrincipal, DbSession, Principal, PrincipalKind
from imladris.server.codes import next_code
from imladris.server.features.incident_status.service import record_change
from imladris.server.features.incidents.access import AsLead, AsViewer, lock_incident
from imladris.server.features.incidents.audit_masks import apply_masks, masked
from imladris.server.features.incidents.counters import count_all, incident_counter
from imladris.server.features.incidents.departures import run_departures
from imladris.server.features.incidents.member_access import restricted_names
from imladris.server.features.incidents.models import Incident, IncidentStatus, Membership, Role
from imladris.server.features.incidents.schemas import (
    AuditEntryOut,
    IncidentCreate,
    IncidentOut,
    MemberIn,
    MemberOut,
    RoleChange,
)

router = APIRouter(prefix="/incidents", tags=["incidents"])


@incident_counter("members")
def _count_members(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, int]:
    rows = session.execute(
        sa.select(Membership.incident_id, sa.func.count())
        .where(Membership.incident_id.in_(ids), Membership.deleted_at.is_(None))
        .group_by(Membership.incident_id)
    )
    return {incident_id: n for incident_id, n in rows}


def _incident_out(session: Session, pairs: list[tuple[Incident, Role]]) -> list[IncidentOut]:
    ids = [i.id for i, _ in pairs]
    last = {
        incident_id: at
        for incident_id, at in session.execute(
            sa.select(AuditEntry.incident_id, sa.func.max(AuditEntry.occurred_at))
            .where(AuditEntry.incident_id.in_(ids))
            .group_by(AuditEntry.incident_id)
        )
    }
    counts = count_all(session, ids)
    return [
        IncidentOut(
            code=i.code,
            title=i.title,
            summary=i.summary,
            status=i.status,
            your_role=role,
            created_at=i.created_at,
            last_activity_at=last.get(i.id) or i.created_at,
            counts=counts[i.id],
        )
        for i, role in pairs
    ]


def _human_named(session: Session, username: str) -> Principal:
    principal = session.scalar(
        sa.select(Principal).where(
            Principal.username == username, Principal.kind == PrincipalKind.HUMAN
        )
    )
    if principal is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            f"No one called {username} has signed in yet",
        )
    return principal


def _memberships(session: Session, incident: Incident) -> list[Membership]:
    return list(
        session.scalars(
            sa.select(Membership)
            .where(Membership.incident_id == incident.id, Membership.deleted_at.is_(None))
            .order_by(Membership.created_at)
        )
    )


def _add_member(session: Session, incident: Incident, member: MemberIn) -> None:
    principal = _human_named(session, member.username)
    lock_incident(session, incident)
    existing = {m.principal_id for m in _memberships(session, incident)}
    already = HTTPException(status.HTTP_409_CONFLICT, f"{member.username} is already a member")
    if principal.id in existing:
        raise already
    try:
        with session.begin_nested():
            session.add(
                Membership(incident_id=incident.id, principal_id=principal.id, role=member.role)
            )
            session.flush()
    except sa.exc.IntegrityError as exc:
        raise already from exc


@router.get("")
def list_incidents(session: DbSession, principal: CurrentPrincipal) -> list[IncidentOut]:
    """Incidents the caller is a member of, most recent activity first."""
    rows = session.execute(
        sa.select(Incident, Membership.role)
        .join(Membership, Membership.incident_id == Incident.id)
        .where(
            Membership.principal_id == principal.id,
            Membership.deleted_at.is_(None),
            Incident.deleted_at.is_(None),
        )
    )
    out = _incident_out(session, list(rows))
    return sorted(out, key=lambda i: i.last_activity_at, reverse=True)


@router.post("", status_code=status.HTTP_201_CREATED)
def create_incident(
    body: IncidentCreate, session: DbSession, principal: CurrentPrincipal
) -> IncidentOut:
    """Open an Incident; the caller becomes its Lead."""
    if principal.kind is not PrincipalKind.HUMAN:
        raise HTTPException(status.HTTP_403_FORBIDDEN, "Only humans open Incidents")
    incident = Incident(
        code=next_code(session, "INC", width=4), title=body.title, summary=body.summary
    )
    session.add(incident)
    session.flush()
    session.add(Membership(incident_id=incident.id, principal_id=principal.id, role=Role.LEAD))
    session.flush()
    for member in body.members:
        _add_member(session, incident, member)
    record_change(
        session,
        incident,
        None,
        IncidentStatus.OPEN,
        "Incident opened",
        "set",
        at=incident.created_at,
    )
    session.commit()
    return _incident_out(session, [(incident, Role.LEAD)])[0]


@router.get("/{incident_code}")
def get_incident(access: AsViewer, session: DbSession) -> IncidentOut:
    return _incident_out(session, [(access.incident, access.role)])[0]


@router.get("/{incident_code}/members")
def list_members(access: AsViewer, session: DbSession) -> list[MemberOut]:
    member = aliased(Principal)
    adder = aliased(Principal)
    rows = session.execute(
        sa.select(Membership, member, adder.username)
        .join(member, member.id == Membership.principal_id)
        .join(adder, adder.id == Membership.created_by)
        .where(Membership.incident_id == access.incident.id, Membership.deleted_at.is_(None))
        .order_by(Membership.created_at, member.username)
    )
    named = restricted_names(session, access)
    return [
        MemberOut(
            username=p.username,
            display_name=p.display_name,
            role=m.role,
            added_by=added_by,
            added_at=m.created_at,
            restricted_evidence=named.get(p.username, []),
        )
        for m, p, added_by in rows
    ]


@router.post("/{incident_code}/members", status_code=status.HTTP_201_CREATED)
def add_member(body: MemberIn, access: AsLead, session: DbSession) -> list[MemberOut]:
    _add_member(session, access.incident, body)
    session.commit()
    return list_members(access, session)


def _membership_of(session: Session, incident: Incident, username: str) -> Membership:
    principal = _human_named(session, username)
    for m in _memberships(session, incident):
        if m.principal_id == principal.id:
            return m
    raise HTTPException(status.HTTP_404_NOT_FOUND, f"{username} is not a member")


def _ensure_another_lead(session: Session, incident: Incident, leaving: Membership) -> None:
    lock_incident(session, incident)
    leads = [m for m in _memberships(session, incident) if m.role is Role.LEAD]
    if leads == [leaving]:
        raise HTTPException(status.HTTP_409_CONFLICT, "Last Lead. Make another member Lead first.")


@router.patch("/{incident_code}/members/{username}")
def change_role(
    username: str, body: RoleChange, access: AsLead, session: DbSession
) -> list[MemberOut]:
    membership = _membership_of(session, access.incident, username)
    if membership.role is Role.LEAD and body.role is not Role.LEAD:
        _ensure_another_lead(session, access.incident, membership)
    membership.role = body.role
    session.commit()
    return list_members(access, session)


@router.delete("/{incident_code}/members/{username}", status_code=status.HTTP_204_NO_CONTENT)
def remove_member(username: str, access: AsLead, session: DbSession) -> Response:
    membership = _membership_of(session, access.incident, username)
    if membership.role is Role.LEAD:
        _ensure_another_lead(session, access.incident, membership)
    run_departures(session, access.incident, _human_named(session, username))
    membership.soft_delete()
    session.commit()
    return Response(status_code=status.HTTP_204_NO_CONTENT)


@router.get("/{incident_code}/audit")
def list_audit(
    access: AsViewer, session: DbSession, limit: Annotated[int, Query(ge=1, le=1000)] = 200
) -> list[AuditEntryOut]:
    """The Incident's audit log, newest first."""
    rows = list(
        session.execute(
            sa.select(AuditEntry, Principal.username)
            .join(Principal, Principal.id == AuditEntry.author_id)
            .where(AuditEntry.incident_id == access.incident.id)
            .order_by(AuditEntry.id.desc())
            .limit(limit)
        )
    )
    cut = apply_masks(session, access, [e for e, _ in rows])
    return [
        AuditEntryOut(
            occurred_at=e.occurred_at,
            author=author,
            entity_type=e.entity_type,
            action=e.action,
            before=masked(e.before, cut[e.id].keep) if e.id in cut else e.before,
            after=masked(e.after, cut[e.id].keep) if e.id in cut else e.after,
        )
        for e, author in rows
    ]
