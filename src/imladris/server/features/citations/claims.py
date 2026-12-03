"""Resolve a claim by code, so Evidence can be cited from, and list what cites it.

Each claim type that can cite Evidence registers here. A new type adds a `ClaimKind`.
"""

import uuid
from collections.abc import Callable, Collection
from dataclasses import dataclass

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.features.citations.models import ClaimType
from imladris.server.features.events.models import ClockSkew, Event
from imladris.server.features.findings.models import Finding
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.reference_data.models import ReferenceLink
from imladris.server.features.review.models import ReviewKind, ReviewState
from imladris.server.features.review.states import claim_states
from imladris.server.features.verdicts.models import Verdict


@dataclass(frozen=True)
class ClaimInfo:
    code: str
    summary: str
    review_state: ReviewState


@dataclass(frozen=True)
class ClaimKind:
    type: ClaimType
    find: Callable[[Session, uuid.UUID, str], uuid.UUID | None]
    describe: Callable[[Session, Collection[uuid.UUID]], dict[uuid.UUID, ClaimInfo]]


Claim = (
    type[Finding]
    | type[Event]
    | type[Verdict]
    | type[Relationship]
    | type[ReferenceLink]
    | type[Observation]
)


def _by_code(model: Claim, incident_id: uuid.UUID, code: str, session: Session) -> uuid.UUID | None:
    return session.scalar(
        sa.select(model.id).where(
            model.incident_id == incident_id,
            model.code == code,
            model.deleted_at.is_(None),
        )
    )


def _relationships(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    ends = Observation
    rows = session.execute(
        sa.select(Relationship, ends.name)
        .join(ends, ends.id == Relationship.source_id)
        .where(Relationship.id.in_(ids))
    )
    targets = {
        r.id: t
        for r, t in session.execute(
            sa.select(Relationship, ends.name)
            .join(ends, ends.id == Relationship.target_id)
            .where(Relationship.id.in_(ids))
        )
    }
    found = list(rows)
    states = claim_states(session, ReviewKind.RELATIONSHIP, [r.id for r, _ in found])
    return {
        r.id: ClaimInfo(r.code, f"{source} {r.type} {targets[r.id]}", states[r.id])
        for r, source in found
    }


def _findings(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    found = list(session.scalars(sa.select(Finding).where(Finding.id.in_(ids))))
    states = claim_states(session, ReviewKind.FINDING, [f.id for f in found])
    return {f.id: ClaimInfo(f.code, f.statement, states[f.id]) for f in found}


def _observations(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    return {
        o.id: ClaimInfo(o.code, o.name, ReviewState.ACCEPTED)
        for o in session.scalars(sa.select(Observation).where(Observation.id.in_(ids)))
    }


def _verdicts(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    rows = session.execute(
        sa.select(Verdict, Observation.name)
        .join(Observation, Observation.id == Verdict.observation_id)
        .where(Verdict.id.in_(ids))
    )
    found = list(rows)
    states = claim_states(session, ReviewKind.VERDICT, [v.id for v, _ in found])
    return {v.id: ClaimInfo(v.code, f"{name} is {v.verdict}", states[v.id]) for v, name in found}


def _links(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    from imladris.server.features.reference_data.models import ReferenceItem

    rows = session.execute(
        sa.select(ReferenceLink, ReferenceItem.name)
        .join(ReferenceItem, ReferenceItem.id == ReferenceLink.reference_id)
        .where(ReferenceLink.id.in_(ids))
    )
    found = list(rows)
    states = claim_states(session, ReviewKind.REFERENCE_LINK, [x.id for x, _ in found])
    return {x.id: ClaimInfo(x.code, f"{x.type} {name}", states[x.id]) for x, name in found}


def _events(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    found = list(session.scalars(sa.select(Event).where(Event.id.in_(ids))))
    states = claim_states(session, ReviewKind.EVENT, [e.id for e in found])
    return {e.id: ClaimInfo(e.code, e.description, states[e.id]) for e in found}


def _skews(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    rows = session.execute(
        sa.select(ClockSkew.id, Observation.code, Observation.name)
        .join(Observation, Observation.id == ClockSkew.host_id)
        .where(ClockSkew.id.in_(ids))
    )
    return {
        i: ClaimInfo(code, f"Clock Skew of {name}", ReviewState.ACCEPTED) for i, code, name in rows
    }


KINDS: list[ClaimKind] = [
    ClaimKind(
        ClaimType.RELATIONSHIP,
        lambda s, i, c: _by_code(Relationship, i, c, s),
        _relationships,
    ),
    ClaimKind(
        ClaimType.REFERENCE_LINK,
        lambda s, i, c: _by_code(ReferenceLink, i, c, s),
        _links,
    ),
    ClaimKind(ClaimType.FINDING, lambda s, i, c: _by_code(Finding, i, c, s), _findings),
    ClaimKind(ClaimType.EVENT, lambda s, i, c: _by_code(Event, i, c, s), _events),
    ClaimKind(ClaimType.CLOCK_SKEW, lambda s, i, c: None, _skews),
    ClaimKind(ClaimType.VERDICT, lambda s, i, c: _by_code(Verdict, i, c, s), _verdicts),
    ClaimKind(ClaimType.OBSERVATION, lambda s, i, c: _by_code(Observation, i, c, s), _observations),
]


def find_claim(
    session: Session, incident_id: uuid.UUID, code: str
) -> tuple[ClaimType, uuid.UUID] | None:
    for kind in KINDS:
        found = kind.find(session, incident_id, code)
        if found is not None:
            return kind.type, found
    return None


def describe(
    session: Session, claim_type: ClaimType, ids: Collection[uuid.UUID]
) -> dict[uuid.UUID, ClaimInfo]:
    kind = next(k for k in KINDS if k.type == claim_type)
    return kind.describe(session, ids)
