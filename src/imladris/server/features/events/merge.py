import uuid

import sqlalchemy as sa
from pydantic import BaseModel, TypeAdapter
from sqlalchemy.orm import Session

from imladris.server.auth import Principal
from imladris.server.features.events.models import Event, EventLink
from imladris.server.features.observations.merge_registry import (
    MergeContribution,
    MergePair,
    Participant,
    ProposedClaims,
)
from imladris.server.features.observations.models import Observation
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState


class EventLinksMoved(BaseModel):
    moved: list[uuid.UUID]
    dropped: list[uuid.UUID]


def _links(session: Session, observation: Observation) -> list[EventLink]:
    return list(
        session.scalars(
            sa.select(EventLink)
            .where(EventLink.observation_id == observation.id, EventLink.deleted_at.is_(None))
            .order_by(EventLink.created_at, EventLink.id)
        )
    )


def _already_linked(session: Session, link: EventLink, survivor: Observation) -> bool:
    return (
        session.scalar(
            sa.select(sa.func.count())
            .select_from(EventLink)
            .where(
                EventLink.event_id == link.event_id,
                EventLink.observation_id == survivor.id,
                EventLink.deleted_at.is_(None),
            )
        )
        or 0
    ) > 0


def _count(pair: MergePair) -> int:
    return len({link.event_id for link in _links(pair.session, pair.absorbed)})


def _move(pair: MergePair) -> EventLinksMoved:
    moved: list[uuid.UUID] = []
    dropped: list[uuid.UUID] = []
    for link in _links(pair.session, pair.absorbed):
        if _already_linked(pair.session, link, pair.survivor):
            link.soft_delete()
            dropped.append(link.id)
        else:
            link.observation_id = pair.survivor.id
            moved.append(link.id)
        pair.session.flush()
    return EventLinksMoved(moved=moved, dropped=dropped)


def _restore(pair: MergePair, stored: EventLinksMoved) -> None:
    for lid in stored.moved:
        pair.session.get_one(EventLink, lid).observation_id = pair.absorbed.id
    for lid in stored.dropped:
        link = pair.session.get_one(EventLink, lid)
        link.deleted_at = None
        link.deleted_by = None


def _proposed(pair: MergePair) -> ProposedClaims:
    event_ids = {link.event_id for link in _links(pair.session, pair.absorbed)}
    rows = pair.session.execute(
        sa.select(Event, Principal)
        .join(ClaimReview, ClaimReview.claim_id == Event.id)
        .join(Principal, Principal.id == Event.created_by)
        .where(
            Event.id.in_(event_ids),
            Event.deleted_at.is_(None),
            ClaimReview.claim_kind == ReviewKind.EVENT,
            ClaimReview.state == ReviewState.PROPOSED,
            ClaimReview.deleted_at.is_(None),
        )
        .order_by(Event.code)
    )
    return [(e.code, who) for e, who in rows]


MERGE = MergeContribution(
    (
        Participant(
            "events",
            "Events",
            None,
            70,
            TypeAdapter(EventLinksMoved),
            _count,
            _move,
            _restore,
            _proposed,
        ),
    )
)
