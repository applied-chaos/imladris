import uuid

import sqlalchemy as sa
from pydantic import BaseModel, TypeAdapter
from sqlalchemy.orm import Session

from imladris.server.features.observations.lookup import key_holder
from imladris.server.features.observations.merge_engine import (
    apply_attributes,
    keep_survivor,
    merge_into,
    parse_attributes,
    reverse_merge,
)
from imladris.server.features.observations.merge_registry import (
    Collisions,
    MergePair,
    Participant,
)
from imladris.server.features.observations.models import Kind, Observation, ObservationMerge


class ChildrenMoved(BaseModel):
    redirected: list[uuid.UUID]
    merged: list[uuid.UUID]


def _pointing_at(
    session: Session, absorbed: Observation, kinds: list[Kind], attribute: str
) -> list[Observation]:
    return list(
        session.scalars(
            sa.select(Observation)
            .where(
                Observation.incident_id == absorbed.incident_id,
                Observation.deleted_at.is_(None),
                Observation.merged_into_id.is_(None),
                Observation.kind.in_(kinds),
                Observation.attributes[attribute].as_string() == absorbed.code,
            )
            .order_by(Observation.code)
        )
    )


def _twin(pair: MergePair, child: Observation, attribute: str) -> Observation | None:
    """The survivor's own record that `child` would collide with once it points at the survivor."""
    moved = parse_attributes(Kind(child.kind), {**child.attributes, attribute: pair.survivor.code})
    return key_holder(
        pair.session, pair.incident, Kind(child.kind), moved.natural_key(), other_than=child.id
    )


def _rehome(pair: MergePair, children: list[Observation], attribute: str) -> ChildrenMoved:
    redirected: list[uuid.UUID] = []
    merged: list[uuid.UUID] = []
    for child in children:
        twin = _twin(pair, child, attribute)
        if twin is None:
            apply_attributes(
                pair.session,
                pair.incident,
                child,
                {**child.attributes, attribute: pair.survivor.code},
            )
            redirected.append(child.id)
        else:
            record, _ = merge_into(
                pair.session,
                pair.incident,
                child,
                twin,
                keep_survivor(twin, child),
                list(pair.citations),
            )
            merged.append(record.id)
    return ChildrenMoved(redirected=redirected, merged=merged)


def _unhome(pair: MergePair, stored: ChildrenMoved, attribute: str) -> None:
    for mid in reversed(stored.merged):
        reverse_merge(pair.session, pair.incident, pair.session.get_one(ObservationMerge, mid))
    for oid in stored.redirected:
        child = pair.session.get_one(Observation, oid)
        apply_attributes(
            pair.session, pair.incident, child, {**child.attributes, attribute: pair.absorbed.code}
        )


def _collisions(pair: MergePair, children: list[Observation], attribute: str) -> Collisions:
    twins = ((child, _twin(pair, child, attribute)) for child in children)
    return [(child.code, twin.code) for child, twin in twins if twin is not None]


_HOSTED = [Kind.SERVICE, Kind.FILE]
_EXPOSED = [Kind.EXPOSURE]


def _referrers(pair: MergePair) -> list[Observation]:
    return _pointing_at(pair.session, pair.absorbed, _HOSTED, "host")


def _exposures(pair: MergePair) -> list[Observation]:
    return _pointing_at(pair.session, pair.absorbed, _EXPOSED, "target")


REFERENCES = Participant(
    "references",
    "Services and Files on the Host",
    frozenset({Kind.HOST}),
    20,
    TypeAdapter(ChildrenMoved),
    lambda pair: len(_referrers(pair)),
    lambda pair: _rehome(pair, _referrers(pair), "host"),
    lambda pair, stored: _unhome(pair, stored, "host"),
    collider=lambda pair: _collisions(pair, _referrers(pair), "host"),
)

EXPOSURES = Participant(
    "exposures",
    "Exposures",
    frozenset({Kind.HOST, Kind.SERVICE}),
    30,
    TypeAdapter(ChildrenMoved),
    lambda pair: len(_exposures(pair)),
    lambda pair: _rehome(pair, _exposures(pair), "target"),
    lambda pair, stored: _unhome(pair, stored, "target"),
    collider=lambda pair: _collisions(pair, _exposures(pair), "target"),
)
