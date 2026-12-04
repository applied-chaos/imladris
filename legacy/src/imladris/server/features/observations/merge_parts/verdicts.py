import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.features.observations.merge_parts.proposals import proposed_among
from imladris.server.features.observations.merge_registry import (
    MergePair,
    Participant,
    ProposedClaims,
    ids_snapshot,
)
from imladris.server.features.observations.models import Observation
from imladris.server.features.review.models import ReviewKind
from imladris.server.features.verdicts.models import Verdict


def _live(session: Session, observation: Observation) -> list[Verdict]:
    return list(
        session.scalars(
            sa.select(Verdict)
            .where(Verdict.observation_id == observation.id, Verdict.deleted_at.is_(None))
            .order_by(Verdict.code)
        )
    )


def _count(pair: MergePair) -> int:
    return len(_live(pair.session, pair.absorbed))


def _move(pair: MergePair) -> list[uuid.UUID]:
    moved = _live(pair.session, pair.absorbed)
    for verdict in moved:
        verdict.observation_id = pair.survivor.id
    return [v.id for v in moved]


def _restore(pair: MergePair, stored: list[uuid.UUID]) -> None:
    for vid in stored:
        pair.session.get_one(Verdict, vid).observation_id = pair.absorbed.id


def _proposed(pair: MergePair) -> ProposedClaims:
    return proposed_among(pair.session, ReviewKind.VERDICT, _live(pair.session, pair.absorbed))


VERDICTS = Participant(
    "verdicts", "Verdicts", None, 40, ids_snapshot(), _count, _move, _restore, _proposed
)
