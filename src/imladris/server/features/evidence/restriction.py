import uuid

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.auth import DbSession, Principal
from imladris.server.features.evidence.access import active_named_rows
from imladris.server.features.evidence.custody import log_custody
from imladris.server.features.evidence.models import CustodyAction, Evidence, EvidenceNamedMember
from imladris.server.features.evidence.paths import EvidencePath
from imladris.server.features.evidence.schemas import EvidenceView, Restriction
from imladris.server.features.evidence.views import evidence_views, find_evidence
from imladris.server.features.incidents.access import AsLead, IncidentAccess, active_membership
from imladris.server.features.incidents.departures import on_member_removed
from imladris.server.features.incidents.member_access import restricted_names_source
from imladris.server.features.incidents.models import Incident, Role

router = APIRouter()


def members_named(
    session: Session, incident: Incident, usernames: list[str], *always: Principal
) -> list[Principal]:
    """The named members: the given usernames plus `always`, each an active Incident member."""
    people: dict[uuid.UUID, Principal] = {p.id: p for p in always}
    for username in usernames:
        principal = session.scalar(sa.select(Principal).where(Principal.username == username))
        if principal is None or active_membership(session, incident, principal) is None:
            raise HTTPException(
                status.HTTP_422_UNPROCESSABLE_CONTENT,
                f"{username} is not a member of this Incident",
            )
        people[principal.id] = principal
    return list(people.values())


def _set_named(
    session: Session, access: IncidentAccess, evidence: Evidence, usernames: list[str]
) -> str | None:
    """Make `usernames` the named list; the custody detail to record, or None when unchanged."""
    wanted = {p.id: p for p in members_named(session, access.incident, usernames)}
    current = active_named_rows(session, evidence.id)
    outsider_lead = bool(current) and access.principal.id not in {r.principal_id for r in current}
    changed = False
    for row in current:
        if row.principal_id in wanted:
            del wanted[row.principal_id]
        else:
            row.soft_delete()
            changed = True
    for principal in wanted.values():
        changed = True
        session.add(
            EvidenceNamedMember(
                incident_id=access.incident.id, evidence_id=evidence.id, principal_id=principal.id
            )
        )
    if not changed:
        return None
    if outsider_lead and access.principal.id in wanted:
        return "A Lead who was not named added themselves."
    return "Named members changed." if current else "Restricted to named members."


@on_member_removed
def _drop_named_rows(session: Session, incident: Incident, leaving: Principal) -> None:
    """A removed member loses their access for good; re-adding them does not restore it."""
    rows = session.scalars(
        sa.select(EvidenceNamedMember).where(
            EvidenceNamedMember.incident_id == incident.id,
            EvidenceNamedMember.principal_id == leaving.id,
            EvidenceNamedMember.deleted_at.is_(None),
        )
    ).all()
    stranded = [
        e.code
        for e in session.scalars(
            sa.select(Evidence).where(Evidence.id.in_([r.evidence_id for r in rows]))
        )
        if {r.principal_id for r in active_named_rows(session, e.id)} == {leaving.id}
    ]
    if stranded:
        raise HTTPException(
            status.HTTP_409_CONFLICT,
            f"{leaving.username} is the only member named on {', '.join(sorted(stranded))}. "
            "Restrict it to someone else first.",
        )
    for row in rows:
        row.soft_delete()


@router.put("/{evidence_code}/restriction")
def restrict_evidence(
    evidence_code: EvidencePath, body: Restriction, access: AsLead, session: DbSession
) -> EvidenceView:
    """Restrict the content to exactly these named members. Lead only; replaces any earlier list.

    A Lead who is not named may add themselves (ADR 0009); every change is a `restriction_changed`
    entry in the Chain of Custody that all members can see, without the names. Other members still
    see that the item exists and its hash. The Evidence row itself is not changed.
    """
    evidence = find_evidence(session, access.incident, evidence_code)
    detail = _set_named(session, access, evidence, body.named_members)
    if detail is not None:
        log_custody(session, evidence, access.principal, CustodyAction.RESTRICTION_CHANGED, detail)
    session.commit()
    return evidence_views(session, access, [evidence])[0]


@router.delete("/{evidence_code}/restriction")
def lift_restriction(
    evidence_code: EvidencePath, access: AsLead, session: DbSession
) -> EvidenceView:
    """Make the content visible to every member again. Lead only; recorded in the custody chain."""
    evidence = find_evidence(session, access.incident, evidence_code)
    rows = active_named_rows(session, evidence.id)
    for row in rows:
        row.soft_delete()
    if rows:
        who = (
            ""
            if access.principal.id in {r.principal_id for r in rows}
            else " by a Lead who was not named"
        )
        log_custody(
            session,
            evidence,
            access.principal,
            CustodyAction.RESTRICTION_CHANGED,
            f"Restriction lifted{who}.",
        )
    session.commit()
    return evidence_views(session, access, [evidence])[0]


@restricted_names_source
def _restricted_names(session: Session, access: IncidentAccess) -> dict[str, list[str]]:
    rows = session.execute(
        sa.select(Principal.username, Evidence.code)
        .join(EvidenceNamedMember, EvidenceNamedMember.principal_id == Principal.id)
        .join(Evidence, Evidence.id == EvidenceNamedMember.evidence_id)
        .where(
            EvidenceNamedMember.incident_id == access.incident.id,
            EvidenceNamedMember.deleted_at.is_(None),
            Evidence.deleted_at.is_(None),
        )
        .order_by(Evidence.code)
    )
    names: dict[str, list[str]] = {}
    for username, code in rows:
        if access.role is Role.LEAD or username == access.principal.username:
            names.setdefault(username, []).append(code)
    return names
