import sqlalchemy as sa
from fastapi import APIRouter, HTTPException

from imladris.server.audit import utcnow
from imladris.server.auth import DbSession, Principal
from imladris.server.codes import next_code
from imladris.server.features.events.models import Event, EventKind, Precision, ReviewState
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
from imladris.server.features.incidents.access import (
    AsViewer,
    IncidentAccess,
    LeadEvenIfClosed,
)
from imladris.server.features.incidents.models import Incident, IncidentStatus

router = APIRouter(prefix="/incidents/{incident_code}/status", tags=["incident status"])

PHASES = list(IncidentStatus)
CLOSE_BLOCKED = "An Incident must pass through recovered before it can close."


def _changes(session: DbSession, incident: Incident) -> list[tuple[IncidentStatusChange, str, str]]:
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


def _out(session: DbSession, incident: Incident) -> IncidentStatusOut:
    changes = _changes(session, incident)
    reached = {IncidentStatus.OPEN: incident.created_at}
    for change, _, _ in changes:
        if change.from_status is IncidentStatus.CLOSED:
            reached = {}
        reached[change.to_status] = change.created_at
    current = incident.status
    position = PHASES.index(current)
    phases = [
        PhaseOut(
            status=phase,
            state=(
                PhaseState.CURRENT
                if phase is current
                else PhaseState.DONE
                if i < position
                else PhaseState.NEXT
            ),
            reached_at=reached.get(phase) if i <= position else None,
        )
        for i, phase in enumerate(PHASES)
    ]
    following = PHASES[position + 1] if position + 1 < len(PHASES) else None
    opened_by = session.scalar(
        sa.select(Principal.username).where(Principal.id == incident.created_by)
    )
    return IncidentStatusOut(
        status=current,
        since=reached[current],
        opened_by=opened_by or "",
        next=following,
        read_only=current is IncidentStatus.CLOSED,
        close_blocked=None if current is IncidentStatus.RECOVERED else CLOSE_BLOCKED,
        phases=phases,
        changes=[
            StatusChangeOut(
                event=code,
                at=c.created_at,
                from_status=c.from_status,
                to_status=c.to_status,
                kind=ChangeKind.REOPEN
                if c.from_status is IncidentStatus.CLOSED
                else ChangeKind.ADVANCE,
                note=c.note,
                by=who,
            )
            for c, code, who in reversed(changes)
        ],
    )


def _record(
    session: DbSession, access: IncidentAccess, to: IncidentStatus, note: str, wording: str
) -> None:
    incident = access.incident
    previous = incident.status
    event = Event(
        incident_id=incident.id,
        code=next_code(session, "EVT", incident_id=incident.id),
        kind=EventKind.OTHER,
        description=f"Incident Status {wording}: {previous.value} → {to.value}. {note}",
        starts_at=utcnow(),
        precision=Precision.SECOND,
        review_state=ReviewState.ACCEPTED,
    )
    session.add(event)
    session.flush()
    incident.status = to
    session.add(
        IncidentStatusChange(
            incident_id=incident.id,
            event_id=event.id,
            from_status=previous,
            to_status=to,
            note=note,
        )
    )
    session.commit()


def _lock(session: DbSession, incident: Incident) -> None:
    session.execute(sa.select(Incident.id).where(Incident.id == incident.id).with_for_update())
    session.refresh(incident)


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
    _lock(session, incident)
    if incident.status is IncidentStatus.CLOSED:
        raise HTTPException(409, "The Incident is closed. Reopen it to change its status.")
    expected = PHASES[PHASES.index(incident.status) + 1]
    if body.to is not expected:
        if body.to is IncidentStatus.CLOSED:
            raise HTTPException(422, CLOSE_BLOCKED)
        raise HTTPException(
            422, f"From {incident.status.value} the only next phase is {expected.value}"
        )
    _record(session, access, body.to, body.note, "changed")
    return _out(session, incident)


@router.post("/reopen")
def reopen(body: ReopenIn, access: LeadEvenIfClosed, session: DbSession) -> IncidentStatusOut:
    """Reopen a closed Incident: its status returns to open and writes are allowed again."""
    incident = access.incident
    _lock(session, incident)
    if incident.status is not IncidentStatus.CLOSED:
        raise HTTPException(409, "Only a closed Incident can be reopened")
    _record(session, access, IncidentStatus.OPEN, body.note, "reopened")
    return _out(session, incident)
