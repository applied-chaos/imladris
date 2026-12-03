import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.observations.merge_parts.relationships import moving_relationships
from imladris.server.features.observations.merge_registry import (
    MergePair,
    Participant,
    ids_snapshot,
)
from imladris.server.features.observations.models import Observation


def _on_observation(session: Session, observation: Observation) -> list[Citation]:
    return list(
        session.scalars(
            sa.select(Citation)
            .where(
                Citation.claim_type == ClaimType.OBSERVATION,
                Citation.claim_id == observation.id,
                Citation.deleted_at.is_(None),
            )
            .order_by(Citation.created_at, Citation.id)
        )
    )


def _count(pair: MergePair) -> int:
    on_relationships = pair.session.scalar(
        sa.select(sa.func.count())
        .select_from(Citation)
        .where(
            Citation.claim_type == ClaimType.RELATIONSHIP,
            Citation.claim_id.in_([r.id for r in moving_relationships(pair)]),
            Citation.deleted_at.is_(None),
        )
    )
    return (on_relationships or 0) + len(_on_observation(pair.session, pair.absorbed))


def _move(pair: MergePair) -> list[uuid.UUID]:
    moved = _on_observation(pair.session, pair.absorbed)
    for citation in moved:
        citation.claim_id = pair.survivor.id
    return [c.id for c in moved]


def _restore(pair: MergePair, stored: list[uuid.UUID]) -> None:
    for cid in stored:
        pair.session.get_one(Citation, cid).claim_id = pair.absorbed.id


CITATIONS = Participant("citations", "Citations", None, 60, ids_snapshot(), _count, _move, _restore)
