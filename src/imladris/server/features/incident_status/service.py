from datetime import datetime

from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.codes import next_code
from imladris.server.features.events.models import Event, EventKind, Precision, ReviewState
from imladris.server.features.incident_status.models import IncidentStatusChange
from imladris.server.features.incidents.models import Incident, IncidentStatus


def record_change(
    session: Session,
    incident: Incident,
    previous: IncidentStatus | None,
    to: IncidentStatus,
    note: str,
    wording: str,
    *,
    at: datetime | None = None,
) -> None:
    """Record a status change as an Event and set `incident.status`; the caller commits."""
    event = Event(
        incident_id=incident.id,
        code=next_code(session, "EVT", incident_id=incident.id),
        kind=EventKind.OTHER,
        description=(
            f"Incident Status {wording}: {previous.value if previous else 'none'} → {to.value}. "
            f"{note}"
        ),
        starts_at=at or utcnow(),
        precision=Precision.SECOND,
        review_state=ReviewState.ACCEPTED,
    )
    session.add(event)
    session.flush()
    session.add(
        IncidentStatusChange(
            incident_id=incident.id,
            event_id=event.id,
            from_status=previous,
            to_status=to,
            note=note,
        )
    )
    incident.status = to
