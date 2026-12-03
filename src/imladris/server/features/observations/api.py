import uuid
from datetime import datetime
from typing import Annotated, Any

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Path, Query
from pydantic import TypeAdapter, ValidationError
from sqlalchemy.orm import Session

from imladris.server.audit import AuditEntry
from imladris.server.auth import DbSession, Principal
from imladris.server.codes import next_code
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.citations.schemas import CitationIn, CitationOut
from imladris.server.features.citations.service import (
    add_citation,
    citations_for,
    remove_citation,
)
from imladris.server.features.incidents.access import AsAnalyst, AsViewer
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import (
    CODE_PREFIX,
    Kind,
    Observation,
    Relationship,
)
from imladris.server.features.observations.schemas import (
    KIND_MODELS,
    ObservationDetail,
    ObservationIn,
    ObservationOut,
    ObservationPatch,
    RelationshipIn,
    RelationshipOut,
    RelationshipRef,
    RelationshipTypeOut,
    confidence_label,
)
from imladris.server.features.observations.vocabulary import RELATIONSHIP_TYPES

router = APIRouter(prefix="/incidents/{incident_code}", tags=["observations"])

ObservationPath = Annotated[str, Path(pattern=r"^[A-Z]{2}-\d+$")]
RelationshipPath = Annotated[str, Path(pattern=r"^RL-\d+$")]
_PREFIX_KIND = {prefix: kind for kind, prefix in CODE_PREFIX.items()}


def _live(incident: Incident) -> list[Any]:
    return [Observation.incident_id == incident.id, Observation.deleted_at.is_(None)]


def _find(session: Session, incident: Incident, code: str) -> Observation:
    found = session.scalar(sa.select(Observation).where(*_live(incident), Observation.code == code))
    if found is None:
        raise HTTPException(404, "Observation not found")
    return found


def _check_host(session: Session, incident: Incident, code: str | None) -> None:
    if code is None:
        return
    host = session.scalar(sa.select(Observation).where(*_live(incident), Observation.code == code))
    if host is None or host.kind != Kind.HOST:
        raise HTTPException(422, f"{code} is not a Host in this Incident")


def _taken(
    session: Session,
    incident: Incident,
    kind: Kind,
    key: str,
    *,
    other_than: uuid.UUID | None = None,
) -> None:
    clash = session.scalar(
        sa.select(Observation.code).where(
            *_live(incident),
            Observation.kind == kind,
            Observation.natural_key == key,
            Observation.id != (other_than or uuid.UUID(int=0)),
        )
    )
    if clash:
        raise HTTPException(409, f"Already recorded in this Incident as {clash}")


def _updated(session: Session, ids: list[uuid.UUID]) -> dict[uuid.UUID, datetime]:
    return dict(
        session.execute(
            sa.select(AuditEntry.entity_id, sa.func.max(AuditEntry.occurred_at))
            .where(AuditEntry.entity_id.in_(ids))
            .group_by(AuditEntry.entity_id)
        ).all()
    )


def _out(session: Session, items: list[Observation]) -> list[ObservationOut]:
    ids = [o.id for o in items]
    names = dict(
        session.execute(
            sa.select(Principal.id, Principal.username).where(
                Principal.id.in_({o.created_by for o in items})
            )
        ).all()
    )
    updated = _updated(session, ids)
    counts: dict[uuid.UUID, int] = {}
    for column in (Relationship.source_id, Relationship.target_id):
        for oid, n in session.execute(
            sa.select(column, sa.func.count())
            .where(column.in_(ids), Relationship.deleted_at.is_(None))
            .group_by(column)
        ):
            counts[oid] = counts.get(oid, 0) + n
    return [
        ObservationOut(
            code=o.code,
            kind=Kind(o.kind),
            name=o.name,
            attributes=o.attributes,
            created_by=names[o.created_by],
            created_at=o.created_at,
            updated_at=updated.get(o.id, o.created_at),
            relationships=counts.get(o.id, 0),
        )
        for o in items
    ]


def _relationships(session: Session, items: list[Relationship]) -> list[RelationshipOut]:
    ends = {
        o.id: o
        for o in session.scalars(
            sa.select(Observation).where(
                Observation.id.in_({i for r in items for i in (r.source_id, r.target_id)})
            )
        )
    }
    names = dict(
        session.execute(
            sa.select(Principal.id, Principal.username).where(
                Principal.id.in_({r.created_by for r in items})
            )
        ).all()
    )
    cites = citations_for(session, ClaimType.RELATIONSHIP, [r.id for r in items])

    def ref(oid: uuid.UUID) -> RelationshipRef:
        o = ends[oid]
        return RelationshipRef(code=o.code, kind=Kind(o.kind), name=o.name)

    return [
        RelationshipOut(
            code=r.code,
            type=r.type,
            source=ref(r.source_id),
            target=ref(r.target_id),
            start_time=r.start_time,
            stop_time=r.stop_time,
            confidence=r.confidence,
            confidence_label=confidence_label(r.confidence),
            description=r.description,
            created_by=names[r.created_by],
            created_at=r.created_at,
            citations=cites[r.id],
        )
        for r in items
    ]


@router.post("/observations", status_code=201)
def create_observation(
    body: ObservationIn, access: AsAnalyst, session: DbSession
) -> ObservationOut:
    """Record a Host, IP Address, Domain Name, Network, Service or File seen in this Incident."""
    incident = access.incident
    _check_host(session, incident, getattr(body, "host", None))
    _taken(session, incident, body.kind, body.natural_key())
    observation = Observation(
        incident_id=incident.id,
        kind=body.kind,
        code=next_code(session, CODE_PREFIX[body.kind], incident_id=incident.id),
        natural_key=body.natural_key(),
        name=body.display(),
        attributes=body.model_dump(mode="json", exclude={"kind"}),
    )
    session.add(observation)
    session.commit()
    return _out(session, [observation])[0]


@router.get("/observations")
def list_observations(
    access: AsViewer,
    session: DbSession,
    kind: Annotated[Kind | None, Query()] = None,
    q: Annotated[str | None, Query(description="Matches the code, name or natural key")] = None,
) -> list[ObservationOut]:
    """Observations in the Incident, in the order they were recorded."""
    query = sa.select(Observation).where(*_live(access.incident))
    if kind is not None:
        query = query.where(Observation.kind == kind)
    if q:
        like = f"%{q.lower()}%"
        query = query.where(
            sa.or_(
                sa.func.lower(Observation.code).like(like),
                sa.func.lower(Observation.name).like(like),
                Observation.natural_key.like(like),
            )
        )
    items = session.scalars(query.order_by(Observation.created_at, Observation.code)).all()
    return _out(session, list(items))


@router.get("/observations/{code}")
def get_observation(
    code: ObservationPath, access: AsViewer, session: DbSession
) -> ObservationDetail:
    """One Observation with the Relationships that start or end at it."""
    observation = _find(session, access.incident, code)
    base = _out(session, [observation])[0]
    rels = session.scalars(
        sa.select(Relationship)
        .where(
            Relationship.deleted_at.is_(None),
            sa.or_(
                Relationship.source_id == observation.id, Relationship.target_id == observation.id
            ),
        )
        .order_by(Relationship.code)
    ).all()
    out = _relationships(session, list(rels))
    return ObservationDetail(
        **base.model_dump(),
        outgoing=[r for r in out if r.source.code == code],
        incoming=[r for r in out if r.target.code == code],
    )


@router.patch("/observations/{code}")
def edit_observation(
    code: ObservationPath, body: ObservationPatch, access: AsAnalyst, session: DbSession
) -> ObservationOut:
    """Change an Observation's attributes; the previous values stay in the audit log."""
    observation = _find(session, access.incident, code)
    kind = Kind(observation.kind)
    changes = body.model_dump(exclude_unset=True)
    model = KIND_MODELS[kind]
    foreign = set(changes) - set(model.model_fields)
    if foreign:
        raise HTTPException(422, f"A {kind.value} has no {', '.join(sorted(foreign))}")
    try:
        merged = TypeAdapter(ObservationIn).validate_python(
            {**observation.attributes, **changes, "kind": kind}
        )
    except ValidationError as exc:
        raise HTTPException(422, exc.errors(include_url=False, include_context=False)) from exc
    _check_host(session, access.incident, getattr(merged, "host", None))
    _taken(session, access.incident, kind, merged.natural_key(), other_than=observation.id)
    observation.natural_key = merged.natural_key()
    observation.name = merged.display()
    observation.attributes = merged.model_dump(mode="json", exclude={"kind"})
    session.commit()
    return _out(session, [observation])[0]


@router.get("/relationship-types")
def list_relationship_types(access: AsViewer) -> list[RelationshipTypeOut]:
    """The fixed vocabulary of Relationship types and the kinds each joins."""
    return [
        RelationshipTypeOut(
            name=t.name,
            description=t.description,
            pairs=None if t.pairs is None else sorted(t.pairs),
        )
        for t in RELATIONSHIP_TYPES.values()
    ]


def _find_relationship(session: Session, incident: Incident, code: str) -> Relationship:
    found = session.scalar(
        sa.select(Relationship).where(
            Relationship.incident_id == incident.id,
            Relationship.code == code,
            Relationship.deleted_at.is_(None),
        )
    )
    if found is None:
        raise HTTPException(404, "Relationship not found")
    return found


@router.post("/relationships", status_code=201)
def create_relationship(
    body: RelationshipIn, access: AsAnalyst, session: DbSession
) -> RelationshipOut:
    """Link two Observations with a typed, directed Relationship, optionally citing Evidence."""
    incident = access.incident
    rtype = RELATIONSHIP_TYPES.get(body.type)
    if rtype is None:
        raise HTTPException(422, f"Unknown Relationship type {body.type}")
    ends = {
        o.code: o
        for o in session.scalars(
            sa.select(Observation).where(
                *_live(incident), Observation.code.in_([body.source, body.target])
            )
        )
    }
    for end in (body.source, body.target):
        if end not in ends:
            raise HTTPException(422, f"{end} is not an Observation in this Incident")
    source, target = ends[body.source], ends[body.target]
    if source.id == target.id:
        raise HTTPException(422, "A Relationship needs two different records")
    if not rtype.allows(Kind(source.kind), Kind(target.kind)):
        raise HTTPException(
            422, f"{body.type} cannot join a {source.kind} to a {target.kind}; use related-to"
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
    session.commit()
    return _relationships(session, [relationship])[0]


@router.get("/relationships")
def list_relationships(
    access: AsViewer,
    session: DbSession,
    observation: Annotated[str | None, Query(pattern=r"^[A-Z]{2}-\d+$")] = None,
) -> list[RelationshipOut]:
    """Relationships in the Incident, optionally only those touching one Observation."""
    query = sa.select(Relationship).where(
        Relationship.incident_id == access.incident.id, Relationship.deleted_at.is_(None)
    )
    if observation:
        oid = _find(session, access.incident, observation).id
        query = query.where(sa.or_(Relationship.source_id == oid, Relationship.target_id == oid))
    return _relationships(session, list(session.scalars(query.order_by(Relationship.code))))


@router.get("/relationships/{code}")
def get_relationship(
    code: RelationshipPath, access: AsViewer, session: DbSession
) -> RelationshipOut:
    return _relationships(session, [_find_relationship(session, access.incident, code)])[0]


@router.delete("/relationships/{code}", status_code=204)
def delete_relationship(code: RelationshipPath, access: AsAnalyst, session: DbSession) -> None:
    """Remove a Relationship recorded in error; it stays in the audit log."""
    relationship = _find_relationship(session, access.incident, code)
    relationship.soft_delete()
    for citation in session.scalars(
        sa.select(Citation).where(
            Citation.claim_type == ClaimType.RELATIONSHIP,
            Citation.claim_id == relationship.id,
            Citation.deleted_at.is_(None),
        )
    ):
        citation.soft_delete()
    session.commit()


@router.post("/relationships/{code}/citations", status_code=201)
def cite_for_relationship(
    code: RelationshipPath, body: CitationIn, access: AsAnalyst, session: DbSession
) -> CitationOut:
    """Cite an item of Evidence for a Relationship, with a locator, excerpt and Stance."""
    relationship = _find_relationship(session, access.incident, code)
    citation = add_citation(session, access.incident, ClaimType.RELATIONSHIP, relationship.id, body)
    session.commit()
    return _one(session, citation)


def _one(session: Session, citation: Citation) -> CitationOut:
    return next(
        c
        for c in citations_for(session, ClaimType.RELATIONSHIP, [citation.claim_id])[
            citation.claim_id
        ]
        if c.id == citation.id
    )


@router.delete("/relationships/{code}/citations/{citation_id}", status_code=204)
def uncite_for_relationship(
    code: RelationshipPath, citation_id: uuid.UUID, access: AsAnalyst, session: DbSession
) -> None:
    """Withdraw a Citation added in error; it stays in the audit log."""
    _find_relationship(session, access.incident, code)
    remove_citation(session, access.incident, citation_id)
    session.commit()
