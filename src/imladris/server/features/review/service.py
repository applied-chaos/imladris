import uuid

from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.auth import Principal
from imladris.server.features.incidents.models import Incident
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState
from imladris.server.features.review.states import reviews


def set_state(
    session: Session,
    incident: Incident,
    kind: ReviewKind,
    claim_id: uuid.UUID,
    state: ReviewState,
    reviewer: Principal,
    reason: str,
) -> None:
    row = reviews(session, incident).get((kind, claim_id))
    if row is None:
        if state is ReviewState.ACCEPTED:
            return
        row = ClaimReview(incident_id=incident.id, claim_kind=kind, claim_id=claim_id, state=state)
        session.add(row)
    elif row.state is state:
        return
    row.state = state
    row.reviewed_by = reviewer.id
    row.reviewed_at = utcnow()
    row.reason = reason
