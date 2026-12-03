import uuid
from typing import Literal

import sqlalchemy as sa
from pydantic import BaseModel, TypeAdapter
from sqlalchemy.orm import Session

from imladris.server.features.observations.merge_parts.proposals import proposed_among
from imladris.server.features.observations.merge_registry import (
    MergePair,
    Participant,
    ProposedClaims,
)
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.review.models import ReviewKind


class MovedEnd(BaseModel):
    id: uuid.UUID
    end: Literal["source", "target"]


class RelationshipsMoved(BaseModel):
    moved: list[MovedEnd]
    dropped: list[uuid.UUID]


type Edge = tuple[str, uuid.UUID, uuid.UUID]


def touching(session: Session, observation: Observation) -> list[Relationship]:
    return list(
        session.scalars(
            sa.select(Relationship)
            .where(
                Relationship.deleted_at.is_(None),
                sa.or_(
                    Relationship.source_id == observation.id,
                    Relationship.target_id == observation.id,
                ),
            )
            .order_by(Relationship.code)
        )
    )


def _joins_pair(rel: Relationship, pair: MergePair) -> bool:
    return {rel.source_id, rel.target_id} == {pair.absorbed.id, pair.survivor.id}


def _edge_after(rel: Relationship, pair: MergePair) -> Edge:
    source = pair.survivor.id if rel.source_id == pair.absorbed.id else rel.source_id
    target = pair.survivor.id if rel.target_id == pair.absorbed.id else rel.target_id
    return rel.type, source, target


def _plan(pair: MergePair) -> tuple[list[Relationship], list[Relationship]]:
    """Relationships to move, and those dropped because the survivor already has the edge."""
    have = {(r.type, r.source_id, r.target_id) for r in touching(pair.session, pair.survivor)}
    moving: list[Relationship] = []
    dropped: list[Relationship] = []
    for rel in touching(pair.session, pair.absorbed):
        edge = _edge_after(rel, pair)
        if _joins_pair(rel, pair) or edge in have:
            dropped.append(rel)
        else:
            have.add(edge)
            moving.append(rel)
    return moving, dropped


def moving_relationships(pair: MergePair) -> list[Relationship]:
    return _plan(pair)[0]


def _count(pair: MergePair) -> int:
    return len(moving_relationships(pair))


def _move(pair: MergePair) -> RelationshipsMoved:
    moving, dropped = _plan(pair)
    moved: list[MovedEnd] = []
    for rel in moving:
        end = "source" if rel.source_id == pair.absorbed.id else "target"
        setattr(rel, f"{end}_id", pair.survivor.id)
        moved.append(MovedEnd(id=rel.id, end=end))
    for rel in dropped:
        rel.soft_delete()
    return RelationshipsMoved(moved=moved, dropped=[r.id for r in dropped])


def _restore(pair: MergePair, stored: RelationshipsMoved) -> None:
    for item in stored.moved:
        rel = pair.session.get_one(Relationship, item.id)
        setattr(rel, f"{item.end}_id", pair.absorbed.id)
    for rid in stored.dropped:
        rel = pair.session.get_one(Relationship, rid)
        rel.deleted_at = None
        rel.deleted_by = None


def _proposed(pair: MergePair) -> ProposedClaims:
    return proposed_among(pair.session, ReviewKind.RELATIONSHIP, moving_relationships(pair))


RELATIONSHIPS = Participant(
    "relationships",
    "Relationships",
    None,
    10,
    TypeAdapter(RelationshipsMoved),
    _count,
    _move,
    _restore,
    _proposed,
)
