import uuid
from collections.abc import Collection

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState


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
