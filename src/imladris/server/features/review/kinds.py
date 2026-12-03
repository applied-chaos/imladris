"""Claim kinds that can be reviewed. A later feature (Verdicts, Events) registers its own."""

import uuid
from collections.abc import Callable
from dataclasses import dataclass
from datetime import datetime

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.features.events.models import Event
from imladris.server.features.findings.models import Finding
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.reference_data.models import ReferenceItem, ReferenceLink
from imladris.server.features.review.models import ReviewKind
from imladris.server.features.verdicts.models import Verdict


@dataclass(frozen=True)
class Claim:
    kind: ReviewKind
    id: uuid.UUID
    code: str
    text: str
    confidence: int | None
    author_id: uuid.UUID
    created_at: datetime


@dataclass(frozen=True)
class ClaimKind:
    kind: ReviewKind
    label: str
    prefix: str
    model: type
    load: Callable[[Session, Incident, str | None], list[Claim]]


CLAIM_KINDS: dict[ReviewKind, ClaimKind] = {}


def register_claim_kind(claim_kind: ClaimKind) -> None:
    CLAIM_KINDS[claim_kind.kind] = claim_kind


def kinds_for_code(code: str) -> list[ClaimKind]:
    """Relationships and Reference Data links share the RL prefix, so a code can match two."""
    prefix = code.partition("-")[0]
    return [k for k in CLAIM_KINDS.values() if k.prefix == prefix]


def _findings(session: Session, incident: Incident, code: str | None) -> list[Claim]:
    query = sa.select(Finding).where(
        Finding.incident_id == incident.id, Finding.deleted_at.is_(None)
    )
    if code:
        query = query.where(Finding.code == code)
    return [
        Claim(
            ReviewKind.FINDING, f.id, f.code, f.statement, f.confidence, f.created_by, f.created_at
        )
        for f in session.scalars(query)
    ]


def _relationships(session: Session, incident: Incident, code: str | None) -> list[Claim]:
    query = sa.select(Relationship).where(
        Relationship.incident_id == incident.id, Relationship.deleted_at.is_(None)
    )
    if code:
        query = query.where(Relationship.code == code)
    return [
        Claim(
            ReviewKind.RELATIONSHIP,
            r.id,
            r.code,
            r.type,
            r.confidence,
            r.created_by,
            r.created_at,
        )
        for r in session.scalars(query)
    ]


def _events(session: Session, incident: Incident, code: str | None) -> list[Claim]:
    query = sa.select(Event).where(Event.incident_id == incident.id, Event.deleted_at.is_(None))
    if code:
        query = query.where(Event.code == code)
    return [
        Claim(ReviewKind.EVENT, e.id, e.code, e.description, None, e.created_by, e.created_at)
        for e in session.scalars(query)
    ]


register_claim_kind(ClaimKind(ReviewKind.FINDING, "Finding", "FD", Finding, _findings))
register_claim_kind(
    ClaimKind(ReviewKind.RELATIONSHIP, "Relationship", "RL", Relationship, _relationships)
)
register_claim_kind(ClaimKind(ReviewKind.EVENT, "Event", "EVT", Event, _events))


def _verdicts(session: Session, incident: Incident, code: str | None) -> list[Claim]:
    query = (
        sa.select(Verdict, Observation.name)
        .join(Observation, Observation.id == Verdict.observation_id)
        .where(Verdict.incident_id == incident.id, Verdict.deleted_at.is_(None))
    )
    if code:
        query = query.where(Verdict.code == code)
    return [
        Claim(
            ReviewKind.VERDICT,
            v.id,
            v.code,
            f"{name} is {v.verdict}",
            v.confidence,
            v.created_by,
            v.created_at,
        )
        for v, name in session.execute(query)
    ]


def _reference_links(session: Session, incident: Incident, code: str | None) -> list[Claim]:
    query = (
        sa.select(ReferenceLink, ReferenceItem.name)
        .join(ReferenceItem, ReferenceItem.id == ReferenceLink.reference_id)
        .where(ReferenceLink.incident_id == incident.id, ReferenceLink.deleted_at.is_(None))
    )
    if code:
        query = query.where(ReferenceLink.code == code)
    return [
        Claim(
            ReviewKind.REFERENCE_LINK,
            x.id,
            x.code,
            f"{x.type} {name}",
            x.confidence,
            x.created_by,
            x.created_at,
        )
        for x, name in session.execute(query)
    ]


register_claim_kind(ClaimKind(ReviewKind.VERDICT, "Verdict", "VD", Verdict, _verdicts))
register_claim_kind(
    ClaimKind(
        ReviewKind.REFERENCE_LINK, "Link to Reference Data", "RL", ReferenceLink, _reference_links
    )
)
