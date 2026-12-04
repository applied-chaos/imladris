import uuid
from collections.abc import Callable, Collection
from dataclasses import dataclass
from datetime import datetime

import sqlalchemy as sa
from sqlalchemy.orm import Session, aliased

from imladris.server.features.citations.models import ClaimType
from imladris.server.features.events.models import ClockSkew, Event
from imladris.server.features.findings.models import Finding
from imladris.server.features.observations.models import CODE_PREFIX, Observation, Relationship
from imladris.server.features.reference_data.models import ReferenceItem, ReferenceLink
from imladris.server.features.review.models import ReviewKind, ReviewState
from imladris.server.features.review.states import claim_states
from imladris.server.features.verdicts.models import Verdict


@dataclass(frozen=True)
class ClaimInfo:
    code: str
    summary: str
    review_state: ReviewState
    confidence: int | None
    author_id: uuid.UUID
    created_at: datetime


ClaimModel = (
    type[Finding]
    | type[Event]
    | type[Verdict]
    | type[Relationship]
    | type[ReferenceLink]
    | type[ClockSkew]
)
Describer = Callable[[Session, Collection[uuid.UUID]], dict[uuid.UUID, ClaimInfo]]
IdLoader = Callable[[Session, uuid.UUID, str | None], list[uuid.UUID]]


@dataclass(frozen=True)
class ClaimKind:
    claim_type: ClaimType
    label: str
    prefixes: frozenset[str]
    model: type
    ids: IdLoader
    describe: Describer
    needs_support: bool = True

    @property
    def review_kind(self) -> ReviewKind | None:
        """Set for the claim types an Agent can propose; the rest have no Review State."""
        return ReviewKind(self.claim_type.value) if self.claim_type.value in ReviewKind else None


def _live_ids(model: ClaimModel) -> IdLoader:
    def load(session: Session, incident_id: uuid.UUID, code: str | None) -> list[uuid.UUID]:
        query = sa.select(model.id).where(
            model.incident_id == incident_id, model.deleted_at.is_(None)
        )
        if code is not None:
            query = query.where(model.code == code)
        return list(session.scalars(query))

    return load


def _observation_ids(session: Session, incident_id: uuid.UUID, code: str | None) -> list[uuid.UUID]:
    query = sa.select(Observation.id).where(
        Observation.incident_id == incident_id,
        Observation.deleted_at.is_(None),
        Observation.merged_into_id.is_(None),
    )
    if code is not None:
        query = query.where(Observation.code == code)
    return list(session.scalars(query))


def _relationships(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    target = aliased(Observation)
    found = session.execute(
        sa.select(Relationship, Observation.name, target.name)
        .join(Observation, Observation.id == Relationship.source_id)
        .join(target, target.id == Relationship.target_id)
        .where(Relationship.id.in_(ids))
    ).all()
    states = claim_states(session, ReviewKind.RELATIONSHIP, [r.id for r, _, _ in found])
    return {
        r.id: ClaimInfo(
            r.code,
            f"{source} {r.type} {tgt}",
            states[r.id],
            r.confidence,
            r.created_by,
            r.created_at,
        )
        for r, source, tgt in found
    }


def _findings(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    found = list(session.scalars(sa.select(Finding).where(Finding.id.in_(ids))))
    states = claim_states(session, ReviewKind.FINDING, [f.id for f in found])
    return {
        f.id: ClaimInfo(f.code, f.statement, states[f.id], f.confidence, f.created_by, f.created_at)
        for f in found
    }


def _observations(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    found = list(session.scalars(sa.select(Observation).where(Observation.id.in_(ids))))
    states = claim_states(session, ReviewKind.OBSERVATION, [o.id for o in found])
    return {
        o.id: ClaimInfo(o.code, o.name, states[o.id], None, o.created_by, o.created_at)
        for o in found
    }


def _verdicts(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    found = session.execute(
        sa.select(Verdict, Observation.name)
        .join(Observation, Observation.id == Verdict.observation_id)
        .where(Verdict.id.in_(ids))
    ).all()
    states = claim_states(session, ReviewKind.VERDICT, [v.id for v, _ in found])
    return {
        v.id: ClaimInfo(
            v.code,
            f"{name} is {v.verdict}",
            states[v.id],
            v.confidence,
            v.created_by,
            v.created_at,
        )
        for v, name in found
    }


def _links(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    found = session.execute(
        sa.select(ReferenceLink, ReferenceItem.name)
        .join(ReferenceItem, ReferenceItem.id == ReferenceLink.reference_id)
        .where(ReferenceLink.id.in_(ids))
    ).all()
    states = claim_states(session, ReviewKind.REFERENCE_LINK, [x.id for x, _ in found])
    return {
        x.id: ClaimInfo(
            x.code, f"{x.type} {name}", states[x.id], x.confidence, x.created_by, x.created_at
        )
        for x, name in found
    }


def _events(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    found = list(session.scalars(sa.select(Event).where(Event.id.in_(ids))))
    states = claim_states(session, ReviewKind.EVENT, [e.id for e in found])
    return {
        e.id: ClaimInfo(e.code, e.description, states[e.id], None, e.created_by, e.created_at)
        for e in found
    }


def _skews(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, ClaimInfo]:
    rows = session.execute(
        sa.select(ClockSkew, Observation.name)
        .join(Observation, Observation.id == ClockSkew.host_id)
        .where(ClockSkew.id.in_(ids))
    ).all()
    states = claim_states(session, ReviewKind.CLOCK_SKEW, [s.id for s, _ in rows])
    return {
        s.id: ClaimInfo(
            s.code, f"Clock Skew of {name}", states[s.id], None, s.created_by, s.created_at
        )
        for s, name in rows
    }


CLAIM_KINDS: tuple[ClaimKind, ...] = (
    ClaimKind(
        ClaimType.RELATIONSHIP,
        "Relationship",
        frozenset({"RL"}),
        Relationship,
        _live_ids(Relationship),
        _relationships,
    ),
    ClaimKind(
        ClaimType.REFERENCE_LINK,
        "Reference link",
        frozenset({"RL"}),
        ReferenceLink,
        _live_ids(ReferenceLink),
        _links,
    ),
    ClaimKind(
        ClaimType.FINDING, "Finding", frozenset({"FD"}), Finding, _live_ids(Finding), _findings
    ),
    ClaimKind(ClaimType.EVENT, "Event", frozenset({"EVT"}), Event, _live_ids(Event), _events),
    ClaimKind(
        ClaimType.CLOCK_SKEW,
        "Clock Skew",
        frozenset({"CS"}),
        ClockSkew,
        _live_ids(ClockSkew),
        _skews,
        needs_support=False,
    ),
    ClaimKind(
        ClaimType.VERDICT, "Verdict", frozenset({"VD"}), Verdict, _live_ids(Verdict), _verdicts
    ),
    ClaimKind(
        ClaimType.OBSERVATION,
        "Observation",
        frozenset(CODE_PREFIX.values()),
        Observation,
        _observation_ids,
        _observations,
        needs_support=False,
    ),
)
BY_TYPE: dict[ClaimType, ClaimKind] = {k.claim_type: k for k in CLAIM_KINDS}


def find_claim(
    session: Session, incident_id: uuid.UUID, code: str
) -> tuple[ClaimType, uuid.UUID] | None:
    for kind in CLAIM_KINDS:
        found = kind.ids(session, incident_id, code)
        if found:
            return kind.claim_type, found[0]
    return None
