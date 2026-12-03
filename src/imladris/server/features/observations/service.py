import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.codes import next_code
from imladris.server.features.citations.models import ClaimType
from imladris.server.features.citations.service import add_citation
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import ensure_key_free, live_observations
from imladris.server.features.observations.models import (
    CODE_PREFIX,
    Kind,
    Observation,
    Relationship,
)
from imladris.server.features.observations.schemas import (
    ExposureAttrs,
    ObservationIn,
    RelationshipIn,
)
from imladris.server.features.observations.vocabulary import RELATIONSHIP_TYPES
from imladris.server.features.reference_data.models import ReferenceItem, RefKind


def check_host(session: Session, incident: Incident, code: str | None) -> None:
    if code is None:
        return
    host = session.scalar(
        sa.select(Observation).where(*live_observations(incident), Observation.code == code)
    )
    if host is None or host.kind != Kind.HOST:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"{code} is not a Host in this Incident"
        )


def check_exposure(session: Session, incident: Incident, attrs: object) -> None:
    if not isinstance(attrs, ExposureAttrs):
        return
    target = session.scalar(
        sa.select(Observation).where(*live_observations(incident), Observation.code == attrs.target)
    )
    if target is None or target.kind not in (Kind.HOST, Kind.SERVICE):
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            f"{attrs.target} is not a Host or Service in this Incident",
        )
    if attrs.vulnerability and not session.scalar(
        sa.select(ReferenceItem.id).where(
            ReferenceItem.kind == RefKind.VULNERABILITY,
            ReferenceItem.natural_key == attrs.vulnerability,
            ReferenceItem.deleted_at.is_(None),
        )
    ):
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            f"{attrs.vulnerability} is not in Reference Data; describe the weakness instead",
        )


def record_observation(session: Session, incident: Incident, body: ObservationIn) -> Observation:
    check_host(session, incident, getattr(body, "host", None))
    check_exposure(session, incident, body)
    ensure_key_free(session, incident, body.kind, body.natural_key())
    observation = Observation(
        incident_id=incident.id,
        kind=body.kind,
        code=next_code(session, CODE_PREFIX[body.kind], incident_id=incident.id),
        natural_key=body.natural_key(),
        name=body.display(),
        attributes=body.model_dump(mode="json", exclude={"kind"}),
    )
    session.add(observation)
    session.flush()
    return observation


def record_relationship(session: Session, incident: Incident, body: RelationshipIn) -> Relationship:
    rtype = RELATIONSHIP_TYPES.get(body.type)
    if rtype is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"Unknown Relationship type {body.type}"
        )
    ends = {
        o.code: o
        for o in session.scalars(
            sa.select(Observation).where(
                *live_observations(incident), Observation.code.in_([body.source, body.target])
            )
        )
    }
    for end in (body.source, body.target):
        if end not in ends:
            raise HTTPException(
                status.HTTP_422_UNPROCESSABLE_CONTENT,
                f"{end} is not an Observation in this Incident",
            )
    source, target = ends[body.source], ends[body.target]
    if source.id == target.id:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, "A Relationship needs two different records"
        )
    if not rtype.allows(Kind(source.kind), Kind(target.kind)):
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            f"{body.type} cannot join a {source.kind} to a {target.kind}; use related-to",
        )
    relationship = Relationship(
        incident_id=incident.id,
        code=next_code(session, "RL", incident_id=incident.id),
        type=body.type,
        source_id=source.id,
        target_id=target.id,
        start_time=body.start_time,
        stop_time=body.stop_time,
        confidence=body.confidence,
        description=body.description,
    )
    session.add(relationship)
    session.flush()
    for cite in body.citations:
        add_citation(session, incident, ClaimType.RELATIONSHIP, relationship.id, cite)
    return relationship
