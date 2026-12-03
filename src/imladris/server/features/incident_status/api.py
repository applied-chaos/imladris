import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.auth import DbSession, Principal
from imladris.server.features.events.models import Event
from imladris.server.features.incident_status.models import IncidentStatusChange
from imladris.server.features.incident_status.schemas import (
    ChangeKind,
    IncidentStatusOut,
    PhaseOut,
    PhaseState,
    ReopenIn,
    StatusChangeIn,
    StatusChangeOut,
)
from imladris.server.features.incident_status.service import record_change
from imladris.server.features.incidents.access import (
    AsViewer,
    LeadEvenIfClosed,
    lock_incident,
)
from imladris.server.features.incidents.models import Incident, IncidentStatus
from imladris.server.features.retention import service as retention
from imladris.server.features.retention.schemas import RetentionOut

router = APIRouter(prefix="/incidents/{incident_code}/status", tags=["incident status"])

PHASES = list(IncidentStatus)
CLOSE_BLOCKED = "An Incident must pass through recovered before it can close."


def _changes(session: Session, incident: Incident) -> list[tuple[IncidentStatusChange, str, str]]:
    rows = session.execute(
        sa.select(IncidentStatusChange, Event.code, Principal.username)
        .join(Event, Event.id == IncidentStatusChange.event_id)
        .join(Principal, Principal.id == IncidentStatusChange.created_by)
        .where(
            IncidentStatusChange.incident_id == incident.id,
            IncidentStatusChange.deleted_at.is_(None),
        )
        .order_by(IncidentStatusChange.created_at, IncidentStatusChange.id)
    )
    return [(c, code, who) for c, code, who in rows]


def _phase_state(phase: IncidentStatus, current: IncidentStatus) -> PhaseState:
    if phase is current:
        return PhaseState.CURRENT
    return PhaseState.DONE if PHASES.index(phase) < PHASES.index(current) else PhaseState.NEXT


def _change_kind(change: IncidentStatusChange) -> ChangeKind:
    return ChangeKind.REOPEN if change.from_status is IncidentStatus.CLOSED else ChangeKind.ADVANCE


def _out(session: Session, incident: Incident) -> IncidentStatusOut:
    changes = _changes(session, incident)
    opened_at = changes[0][0].created_at if changes else incident.created_at
    reached = {IncidentStatus.OPEN: opened_at}
    since = opened_at
    for change, _, _ in changes:
        since = change.created_at
        if _change_kind(change) is ChangeKind.REOPEN:
            reached = {IncidentStatus.OPEN: opened_at}
        else:
            reached[change.to_status] = change.created_at
    current = incident.status
    position = PHASES.index(current)
    phases = [
        PhaseOut(
            status=phase,
            state=_phase_state(phase, current),
            reached_at=reached.get(phase) if i <= position else None,
        )
        for i, phase in enumerate(PHASES)
    ]
    following = PHASES[position + 1] if position + 1 < len(PHASES) else None
    period = retention.live_retention(session, incident)
    set_by = (
        session.scalar(sa.select(Principal.username).where(Principal.id == period.created_by))
        if period
        else None
    )
    return IncidentStatusOut(
        status=current,
        since=since,
        next=following,
        read_only=current is IncidentStatus.CLOSED,
        close_blocked=None if current is IncidentStatus.RECOVERED else CLOSE_BLOCKED,
        phases=phases,
        retention=RetentionOut(
            years=period.years,
            closed_at=period.closed_at,
            expires_at=period.expires_at,
            set_by=set_by,
        )
        if period and set_by
        else None,
        default_retention_years=retention.default_years(session),
        changes=[
            StatusChangeOut(
                event=code,
                at=c.created_at,
                from_status=c.from_status,
                to_status=c.to_status,
                kind=_change_kind(c),
                note=c.note,
                by=who,
            )
            for c, code, who in reversed(changes)
        ],
    )


@router.get("")
def get_status(access: AsViewer, session: DbSession) -> IncidentStatusOut:
    """The Incident's phase, when each phase was reached and every change, newest first."""
    return _out(session, access.incident)


@router.post("")
def change_status(
    body: StatusChangeIn, access: LeadEvenIfClosed, session: DbSession
) -> IncidentStatusOut:
    """Move the Incident to the next phase. A Lead only; each change becomes an Event."""
    incident = access.incident
    lock_incident(session, incident)
    if incident.status is IncidentStatus.CLOSED:
        raise HTTPException(
            status.HTTP_409_CONFLICT, "The Incident is closed. Reopen it to change its status."
        )
    expected = PHASES[PHASES.index(incident.status) + 1]
    if body.to is not expected:
        if body.to is IncidentStatus.CLOSED:
            raise HTTPException(status.HTTP_422_UNPROCESSABLE_CONTENT, CLOSE_BLOCKED)
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            f"From {incident.status.value} the only next phase is {expected.value}",
        )
    if body.to is IncidentStatus.CLOSED:
        retention.start_retention(session, incident, body.retention_years)
    elif body.retention_years is not None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            "A Retention Period is set only when the Incident closes",
        )
    record_change(session, incident, incident.status, body.to, body.note, "changed")
    session.commit()
    return _out(session, incident)


@router.post("/reopen")
def reopen(body: ReopenIn, access: LeadEvenIfClosed, session: DbSession) -> IncidentStatusOut:
    """Reopen a closed Incident: its status returns to open and writes are allowed again."""
    incident = access.incident
    lock_incident(session, incident)
    if incident.status is not IncidentStatus.CLOSED:
        raise HTTPException(status.HTTP_409_CONFLICT, "Only a closed Incident can be reopened")
    retention.clear_retention(session, incident)
    record_change(session, incident, incident.status, IncidentStatus.OPEN, body.note, "reopened")
    session.commit()
    return _out(session, incident)
