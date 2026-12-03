import uuid
from collections.abc import Sequence
from typing import Protocol

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.auth import Principal
from imladris.server.features.observations.merge_registry import ProposedClaims
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState


class Claim(Protocol):
    @property
    def id(self) -> uuid.UUID: ...
    @property
    def code(self) -> str: ...
    @property
    def created_by(self) -> uuid.UUID: ...


def proposed_among(session: Session, kind: ReviewKind, claims: Sequence[Claim]) -> ProposedClaims:
    proposed = set(
        session.scalars(
            sa.select(ClaimReview.claim_id).where(
                ClaimReview.claim_kind == kind,
                ClaimReview.claim_id.in_([c.id for c in claims]),
                ClaimReview.state == ReviewState.PROPOSED,
                ClaimReview.deleted_at.is_(None),
            )
        )
    )
    return [(c.code, session.get_one(Principal, c.created_by)) for c in claims if c.id in proposed]
