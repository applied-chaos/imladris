"""What an Incident's `uses` and `attributed-to` links can start from.

Events register their resolver in `SOURCES`, so this module never imports them."""

import uuid
from collections.abc import Callable
from dataclasses import dataclass
from typing import NamedTuple

import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.features.findings.models import Finding
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import live_observations
from imladris.server.features.observations.models import Kind, Observation
from imladris.server.features.reference_data.models import LinkType, RefKind, SourceType


@dataclass(frozen=True)
class Source:
    type: SourceType
    id: uuid.UUID
    code: str
    name: str
    kind: Kind | None = None


Resolver = Callable[[Session, Incident, str], Source | None]


def _observation(session: Session, incident: Incident, code: str) -> Source | None:
    found = session.scalar(
        sa.select(Observation).where(*live_observations(incident), Observation.code == code)
    )
    if found is None:
        return None
    return Source(SourceType.OBSERVATION, found.id, found.code, found.name, Kind(found.kind))


def _finding(session: Session, incident: Incident, code: str) -> Source | None:
    found = session.scalar(
        sa.select(Finding).where(
            Finding.incident_id == incident.id, Finding.code == code, Finding.deleted_at.is_(None)
        )
    )
    return (
        None if found is None else Source(SourceType.FINDING, found.id, found.code, found.statement)
    )


class SourceName(NamedTuple):
    code: str
    name: str


Namer = Callable[[Session, list[uuid.UUID]], dict[uuid.UUID, SourceName]]


def _finding_names(session: Session, ids: list[uuid.UUID]) -> dict[uuid.UUID, SourceName]:
    rows = session.execute(
        sa.select(Finding.id, Finding.code, Finding.statement).where(Finding.id.in_(ids))
    )
    return {i: SourceName(code, statement) for i, code, statement in rows}


NAMERS: dict[SourceType, Namer] = {SourceType.FINDING: _finding_names}

SOURCES: dict[SourceType, Resolver] = {
    SourceType.OBSERVATION: _observation,
    SourceType.FINDING: _finding,
}

_PREFIX_TYPE = {"FD": SourceType.FINDING, "EVT": SourceType.EVENT}


def resolve(session: Session, incident: Incident, code: str) -> Source:
    source_type = _PREFIX_TYPE.get(code.split("-", 1)[0], SourceType.OBSERVATION)
    resolver = SOURCES.get(source_type)
    if resolver is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            f"{source_type.value.capitalize()}s cannot link to Reference Data",
        )
    found = resolver(session, incident, code)
    if found is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"{code} is not a record in this Incident"
        )
    return found


def check_pair(link: LinkType, source: Source, reference_kind: RefKind) -> None:
    if link == LinkType.ATTRIBUTED_TO:
        if source.kind != Kind.THREAT_ACTOR or reference_kind != RefKind.INTRUSION_SET:
            raise HTTPException(
                status.HTTP_422_UNPROCESSABLE_CONTENT,
                "Only a Threat Actor can be attributed-to an Intrusion Set",
            )
    else:
        if reference_kind != RefKind.ATTACK_PATTERN:
            raise HTTPException(
                status.HTTP_422_UNPROCESSABLE_CONTENT, "uses links to an Attack Pattern"
            )
        if source.type == SourceType.OBSERVATION and source.kind != Kind.THREAT_ACTOR:
            raise HTTPException(
                status.HTTP_422_UNPROCESSABLE_CONTENT,
                "Only a Threat Actor, Event or Finding can use an Attack Pattern",
            )
