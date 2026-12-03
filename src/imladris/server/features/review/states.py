import uuid
from collections.abc import Collection

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.auth import Principal
from imladris.server.features.findings.schemas import NodeKey
from imladris.server.features.incidents.models import Incident
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState

Reviews = dict[tuple[ReviewKind, uuid.UUID], ClaimReview]


def claim_states(
    session: Session, kind: ReviewKind, ids: Collection[uuid.UUID]
) -> dict[uuid.UUID, ReviewState]:
    """Review State per claim; a claim with no row is accepted."""
    found = dict(
        session.execute(
            sa.select(ClaimReview.claim_id, ClaimReview.state).where(
                ClaimReview.claim_kind == kind,
                ClaimReview.claim_id.in_(ids),
                ClaimReview.deleted_at.is_(None),
            )
        ).all()
    )
    return {i: found.get(i, ReviewState.ACCEPTED) for i in ids}


def reviews(session: Session, incident: Incident) -> Reviews:
    """Every live review row of the Incident; claims without a row are accepted."""
    rows = session.scalars(
        sa.select(ClaimReview).where(
            ClaimReview.incident_id == incident.id, ClaimReview.deleted_at.is_(None)
        )
    )
    return {(r.claim_kind, r.claim_id): r for r in rows}


def state_of(by_claim: Reviews, kind: ReviewKind, claim_id: uuid.UUID) -> ReviewState:
    row = by_claim.get((kind, claim_id))
    return row.state if row else ReviewState.ACCEPTED


def graph_states(session: Session, incident: Incident) -> dict[NodeKey, ReviewState]:
    return {(r.claim_kind.value, r.claim_id): r.state for r in reviews(session, incident).values()}


def graph_rejecters(session: Session, incident: Incident) -> dict[NodeKey, str]:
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
