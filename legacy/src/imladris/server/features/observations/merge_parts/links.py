import uuid

import sqlalchemy as sa
from pydantic import BaseModel, TypeAdapter
from sqlalchemy.orm import Session

from imladris.server.features.observations.merge_parts.proposals import proposed_among
from imladris.server.features.observations.merge_registry import (
    MergePair,
    Participant,
    ProposedClaims,
)
from imladris.server.features.observations.models import Kind, Observation
from imladris.server.features.reference_data.models import ReferenceLink, SourceType
from imladris.server.features.review.models import ReviewKind


class LinksMoved(BaseModel):
    moved: list[uuid.UUID]
    dropped: list[uuid.UUID]


def _live(session: Session, observation: Observation) -> list[ReferenceLink]:
    return list(
        session.scalars(
            sa.select(ReferenceLink)
            .where(
                ReferenceLink.source_type == SourceType.OBSERVATION,
                ReferenceLink.source_id == observation.id,
                ReferenceLink.deleted_at.is_(None),
            )
            .order_by(ReferenceLink.code)
        )
    )


def _count(pair: MergePair) -> int:
    return len(_live(pair.session, pair.absorbed))


def _move(pair: MergePair) -> LinksMoved:
    have = {(x.type, x.reference_id) for x in _live(pair.session, pair.survivor)}
    moved: list[uuid.UUID] = []
    dropped: list[uuid.UUID] = []
    for link in _live(pair.session, pair.absorbed):
        if (link.type, link.reference_id) in have:
            link.soft_delete()
            dropped.append(link.id)
        else:
            link.source_id = pair.survivor.id
            moved.append(link.id)
    return LinksMoved(moved=moved, dropped=dropped)


def _restore(pair: MergePair, stored: LinksMoved) -> None:
    for lid in stored.moved:
        pair.session.get_one(ReferenceLink, lid).source_id = pair.absorbed.id
    for lid in stored.dropped:
        link = pair.session.get_one(ReferenceLink, lid)
        link.deleted_at = None
        link.deleted_by = None


def _proposed(pair: MergePair) -> ProposedClaims:
    if Kind(pair.absorbed.kind) is not Kind.THREAT_ACTOR:
        return []
    return proposed_among(
        pair.session, ReviewKind.REFERENCE_LINK, _live(pair.session, pair.absorbed)
    )


LINKS = Participant(
    "reference_links",
    "Links to Reference Data",
    frozenset({Kind.THREAT_ACTOR}),
    50,
    TypeAdapter(LinksMoved),
    _count,
    _move,
    _restore,
    _proposed,
)
