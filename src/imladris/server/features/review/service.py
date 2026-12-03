import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.auth import Principal
from imladris.server.features.findings import support
from imladris.server.features.incidents.models import Incident
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState


def reviews(
    session: Session, incident: Incident
) -> dict[tuple[ReviewKind, uuid.UUID], ClaimReview]:
    rows = session.scalars(
        sa.select(ClaimReview).where(
            ClaimReview.incident_id == incident.id, ClaimReview.deleted_at.is_(None)
        )
    )
    return {(r.claim_kind, r.claim_id): r for r in rows}


def state_of(
    found: dict[tuple[ReviewKind, uuid.UUID], ClaimReview], kind: ReviewKind, claim_id: uuid.UUID
) -> ReviewState:
    row = found.get((kind, claim_id))
    return row.state if row else ReviewState.ACCEPTED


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


def _states(session: Session, incident: Incident) -> dict[support.NodeKey, ReviewState]:
    return {(r.claim_kind.value, r.claim_id): r.state for r in reviews(session, incident).values()}


def _rejecters(session: Session, incident: Incident) -> dict[support.NodeKey, str]:
    rows = session.execute(
        sa.select(ClaimReview.claim_kind, ClaimReview.claim_id, Principal.username)
        .join(Principal, Principal.id == ClaimReview.reviewed_by)
        .where(
            ClaimReview.incident_id == incident.id,
            ClaimReview.state == ReviewState.REJECTED,
            ClaimReview.deleted_at.is_(None),
        )
    )
    return {(kind.value, claim_id): who for kind, claim_id, who in rows}


support.REVIEW_STATE_SOURCES.append(_states)
support.REJECTER_SOURCES.append(_rejecters)
