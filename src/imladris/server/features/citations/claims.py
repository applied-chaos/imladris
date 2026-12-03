"""Resolve a claim by code, so Evidence can be cited from, and list what cites it.

Each claim type that can cite Evidence registers here. A new type adds a `ClaimKind`.
"""

import uuid
from collections.abc import Callable, Collection
from dataclasses import dataclass

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.features.citations.models import ClaimType
from imladris.server.features.findings.models import Finding
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.reference_data.models import ReferenceLink
from imladris.server.features.verdicts.models import Verdict
from imladris.server.review import ReviewState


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


def _by_code(model: type, incident_id: uuid.UUID, code: str, session: Session) -> uuid.UUID | None:
    found: uuid.UUID | None = session.scalar(
        sa.select(model.id).where(  # type: ignore[attr-defined]
            model.incident_id == incident_id,  # type: ignore[attr-defined]
            model.code == code,  # type: ignore[attr-defined]
            model.deleted_at.is_(None),  # type: ignore[attr-defined]
        )
    )
    return found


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
    return {
        r.id: ClaimInfo(r.code, f"{source} {r.type} {targets[r.id]}", ReviewState.ACCEPTED)
        for r, source in rows
    }


def _findings(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    return {
        f.id: ClaimInfo(f.code, f.statement, ReviewState.ACCEPTED)
        for f in session.scalars(sa.select(Finding).where(Finding.id.in_(ids)))
    }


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
    return {v.id: ClaimInfo(v.code, f"{name} is {v.verdict}", v.review_state) for v, name in rows}


def _links(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    from imladris.server.features.reference_data.models import ReferenceItem

    rows = session.execute(
        sa.select(ReferenceLink, ReferenceItem.name)
        .join(ReferenceItem, ReferenceItem.id == ReferenceLink.reference_id)
        .where(ReferenceLink.id.in_(ids))
    )
    return {x.id: ClaimInfo(x.code, f"{x.type} {name}", x.review_state) for x, name in rows}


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
