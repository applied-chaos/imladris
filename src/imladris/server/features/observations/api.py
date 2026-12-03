import uuid
from datetime import datetime
from typing import Annotated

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
from imladris.server.features.imports.service import source_imports
from imladris.server.features.incidents.access import AsAnalyst, AsViewer
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.history import ObservationHistoryOut, observation_history
from imladris.server.features.observations.lookup import (
    ensure_key_free,
    find_observation,
    live_observations,
)
from imladris.server.features.observations.merge_engine import (
    moves,
    perform_merge,
    preview_fields,
    proposed_moves,
    reverse_merge,
)
from imladris.server.features.observations.merge_registry import MergePair
from imladris.server.features.observations.models import (
    CODE_PREFIX,
    Kind,
    Observation,
    ObservationMerge,
    Relationship,
)
from imladris.server.features.observations.schemas import (
    KIND_MODELS,
    ExposureAttrs,
    MergeIn,
    MergeOut,
    MergePreviewOut,
    MergeRecordOut,
    ObservationDetail,
    ObservationIn,
    ObservationOut,
    ObservationPatch,
    ProposedMove,
    RelationshipIn,
    RelationshipOut,
    RelationshipRef,
    RelationshipTypeOut,
    confidence_label,
)
from imladris.server.features.observations.vocabulary import RELATIONSHIP_TYPES
from imladris.server.features.reference_data.models import ReferenceItem, RefKind
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState

router = APIRouter(prefix="/incidents/{incident_code}", tags=["observations"])

ObservationPath = Annotated[str, Path(pattern=r"^[A-Z]{2}-\d+$")]
RelationshipPath = Annotated[str, Path(pattern=r"^RL-\d+$")]
_PREFIX_KIND = {prefix: kind for kind, prefix in CODE_PREFIX.items()}


def _check_host(session: Session, incident: Incident, code: str | None) -> None:
    if code is None:
        return
    host = session.scalar(
        sa.select(Observation).where(*live_observations(incident), Observation.code == code)
    )
    if host is None or host.kind != Kind.HOST:
        raise HTTPException(422, f"{code} is not a Host in this Incident")


def _check_exposure(session: Session, incident: Incident, attrs: object) -> None:
    if not isinstance(attrs, ExposureAttrs):
        return
    target = session.scalar(
        sa.select(Observation).where(*live_observations(incident), Observation.code == attrs.target)
    )
    if target is None or target.kind not in (Kind.HOST, Kind.SERVICE):
        raise HTTPException(422, f"{attrs.target} is not a Host or Service in this Incident")
    if attrs.vulnerability and not session.scalar(
        sa.select(ReferenceItem.id).where(
            ReferenceItem.kind == RefKind.VULNERABILITY,
            ReferenceItem.natural_key == attrs.vulnerability,
            ReferenceItem.deleted_at.is_(None),
        )
    ):
        raise HTTPException(
            422, f"{attrs.vulnerability} is not in Reference Data; describe the weakness instead"
        )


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
    sources = source_imports(session, items[0].incident_id, ids) if items else {}
    targets = {o.merged_into_id: o.merged_into_id for o in items if o.merged_into_id is not None}
    merged_codes = dict(
        session.execute(
            sa.select(Observation.id, Observation.code).where(Observation.id.in_(targets))
        ).all()
    )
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
            merged_into=merged_codes.get(o.merged_into_id) if o.merged_into_id else None,
            source_import=sources.get(o.id),
        )
        for o in items
    ]


def _relationships(
    session: Session, items: list[Relationship], viewer: Principal
) -> list[RelationshipOut]:
    ends = {
        o.id: o
        for o in session.scalars(
            sa.select(Observation).where(
                Observation.id.in_({i for r in items for i in (r.source_id, r.target_id)})
            )
        )
    }
    people = {
        pid: (name, kind)
        for pid, name, kind in session.execute(
            sa.select(Principal.id, Principal.username, Principal.kind).where(
                Principal.id.in_({r.created_by for r in items})
            )
        )
    }
    review_states = dict(
        session.execute(
            sa.select(ClaimReview.claim_id, ClaimReview.state).where(
                ClaimReview.claim_kind == ReviewKind.RELATIONSHIP,
                ClaimReview.claim_id.in_([r.id for r in items]),
                ClaimReview.deleted_at.is_(None),
            )
        ).all()
    )
    cites = citations_for(session, ClaimType.RELATIONSHIP, [r.id for r in items], viewer=viewer)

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
            created_by=people[r.created_by][0],
            author_kind=people[r.created_by][1],
            review_state=review_states.get(r.id, ReviewState.ACCEPTED),
            created_at=r.created_at,
            citations=cites[r.id],
        )
        for r in items
    ]


def record_observation(session: Session, incident: Incident, body: ObservationIn) -> Observation:
    _check_host(session, incident, getattr(body, "host", None))
    _check_exposure(session, incident, body)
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


@router.post("/observations", status_code=201)
def create_observation(
    body: ObservationIn, access: AsAnalyst, session: DbSession
) -> ObservationOut:
    """Record something seen in this Incident: a Host, IP Address, Domain Name, Network, Service,
    File, User Account, Identity, Threat Actor or Exposure."""
    observation = record_observation(session, access.incident, body)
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
    query = sa.select(Observation).where(*live_observations(access.incident))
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
    observation = find_observation(session, access.incident, code, tombstones=True)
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
    out = _relationships(session, list(rels), access.principal)
    cites = citations_for(
        session, ClaimType.OBSERVATION, [observation.id], viewer=access.principal
    )[observation.id]
    return ObservationDetail(
        **base.model_dump(),
        outgoing=[r for r in out if r.source.code == code],
        incoming=[r for r in out if r.target.code == code],
        citations=cites,
    )


@router.post("/observations/{code}/citations", status_code=201)
def cite_for_observation(
    code: ObservationPath, body: CitationIn, access: AsAnalyst, session: DbSession
) -> CitationOut:
    """Cite Evidence for an Observation itself, for example the Evidence behind an Exposure."""
    observation = find_observation(session, access.incident, code)
    citation = add_citation(session, access.incident, ClaimType.OBSERVATION, observation.id, body)
    session.commit()
    return next(
        c
        for c in citations_for(
            session, ClaimType.OBSERVATION, [observation.id], viewer=access.principal
        )[observation.id]
        if c.id == citation.id
    )


@router.delete("/observations/{code}/citations/{citation_id}", status_code=204)
def uncite_for_observation(
    code: ObservationPath, citation_id: uuid.UUID, access: AsAnalyst, session: DbSession
) -> None:
    """Withdraw a Citation added in error; it stays in the audit log."""
    find_observation(session, access.incident, code)
    remove_citation(session, access.incident, citation_id)
    session.commit()


@router.patch("/observations/{code}")
def edit_observation(
    code: ObservationPath, body: ObservationPatch, access: AsAnalyst, session: DbSession
) -> ObservationOut:
    """Change an Observation's attributes; the previous values stay in the audit log."""
    observation = find_observation(session, access.incident, code, tombstones=True)
    if observation.merged_into_id is not None:
        raise HTTPException(409, f"{code} was merged into another Observation; edit the survivor")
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
    _check_exposure(session, access.incident, merged)
    ensure_key_free(session, access.incident, kind, merged.natural_key(), other_than=observation.id)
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


def record_relationship(session: Session, incident: Incident, body: RelationshipIn) -> Relationship:
    rtype = RELATIONSHIP_TYPES.get(body.type)
    if rtype is None:
        raise HTTPException(422, f"Unknown Relationship type {body.type}")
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
    return relationship


@router.post("/relationships", status_code=201)
def create_relationship(
    body: RelationshipIn, access: AsAnalyst, session: DbSession
) -> RelationshipOut:
    """Link two Observations with a typed, directed Relationship, optionally citing Evidence."""
    relationship = record_relationship(session, access.incident, body)
    session.commit()
    return _relationships(session, [relationship], access.principal)[0]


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
        oid = find_observation(session, access.incident, observation).id
        query = query.where(sa.or_(Relationship.source_id == oid, Relationship.target_id == oid))
    return _relationships(
        session, list(session.scalars(query.order_by(Relationship.code))), access.principal
    )


@router.get("/relationships/{code}")
def get_relationship(
    code: RelationshipPath, access: AsViewer, session: DbSession
) -> RelationshipOut:
    return _relationships(
        session, [_find_relationship(session, access.incident, code)], access.principal
    )[0]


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
    return _one(session, citation, access.principal)


def _one(session: Session, citation: Citation, viewer: Principal) -> CitationOut:
    return next(
        c
        for c in citations_for(session, ClaimType.RELATIONSHIP, [citation.claim_id], viewer=viewer)[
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


def _merge_records(session: Session, items: list[ObservationMerge]) -> list[MergeRecordOut]:
    codes = dict(
        session.execute(
            sa.select(Observation.id, Observation.code).where(
                Observation.id.in_({i for m in items for i in (m.survivor_id, m.absorbed_id)})
            )
        ).all()
    )
    relationships = dict(
        session.execute(
            sa.select(Relationship.id, Relationship.code).where(
                Relationship.id.in_({m.duplicate_of_id for m in items})
            )
        ).all()
    )
    names = dict(
        session.execute(
            sa.select(Principal.id, Principal.username).where(
                Principal.id.in_(
                    {m.created_by for m in items}
                    | {m.reversed_by for m in items if m.reversed_by is not None}
                )
            )
        ).all()
    )
    return [
        MergeRecordOut(
            id=m.id,
            survivor=codes[m.survivor_id],
            absorbed=codes[m.absorbed_id],
            duplicate_of=relationships[m.duplicate_of_id],
            merged_by=names[m.created_by],
            merged_at=m.created_at,
            reversed=m.reversed_at is not None,
            reversed_by=names[m.reversed_by] if m.reversed_by else None,
            reversed_at=m.reversed_at,
        )
        for m in items
    ]


@router.get("/observations/{code}/history")
def history(
    code: ObservationPath,
    access: AsViewer,
    session: DbSession,
    limit: Annotated[int, Query(ge=1, le=200)] = 50,
    cursor: Annotated[int | None, Query(ge=1, description="`next_cursor` of the last page")] = None,
) -> ObservationHistoryOut:
    """Audit log rows for this Observation and the Relationships, Citations, Merges and Reviews
    that touch it, newest first."""
    observation = find_observation(session, access.incident, code, tombstones=True)
    return observation_history(session, access, observation, limit=limit, cursor=cursor)


@router.get("/observations/{code}/merge-preview")
def preview_merge(
    code: ObservationPath,
    into: Annotated[str, Query(pattern=r"^[A-Z]{2}-\d+$", description="Surviving Observation")],
    access: AsViewer,
    session: DbSession,
) -> MergePreviewOut:
    """Compare two Observations and count what a Merge of `code` into `into` would move."""
    absorbed = find_observation(session, access.incident, code)
    survivor = _merge_target(session, access.incident, into)
    fields = preview_fields(survivor, absorbed)
    pair = MergePair(session, access.incident, absorbed, survivor)
    out = _out(session, [survivor, absorbed])
    return MergePreviewOut(
        survivor=out[0],
        absorbed=out[1],
        fields=fields,
        moves=moves(pair),
        proposed=[
            ProposedMove(code=c, author=who.username, author_kind=who.kind)
            for c, who in proposed_moves(pair)
        ],
    )


def _merge_target(session: Session, incident: Incident, code: str) -> Observation:
    try:
        return find_observation(session, incident, code)
    except HTTPException:
        raise HTTPException(422, f"{code} is not an Observation in this Incident") from None


@router.post("/observations/{code}/merge", status_code=201)
def merge_observation(
    code: ObservationPath, body: MergeIn, access: AsAnalyst, session: DbSession
) -> MergeOut:
    """Merge this Observation into another: record `duplicate-of` with Citations, move its
    Relationships to the survivor and leave a tombstone. Reversible."""
    absorbed = find_observation(session, access.incident, code)
    survivor = _merge_target(session, access.incident, body.into)
    count = moves(MergePair(session, access.incident, absorbed, survivor, body.citations))
    record, duplicate = perform_merge(session, access.incident, absorbed, survivor, body)
    session.commit()
    return MergeOut(
        id=record.id,
        absorbed=code,
        survivor=_out(session, [survivor])[0],
        duplicate_of=_relationships(session, [duplicate], access.principal)[0],
        moves=count,
    )


@router.get("/observations/{code}/merges")
def list_merges(
    code: ObservationPath, access: AsViewer, session: DbSession
) -> list[MergeRecordOut]:
    """Merges this Observation took part in, as survivor or absorbed, newest first."""
    observation = find_observation(session, access.incident, code, tombstones=True)
    records = session.scalars(
        sa.select(ObservationMerge)
        .where(
            sa.or_(
                ObservationMerge.survivor_id == observation.id,
                ObservationMerge.absorbed_id == observation.id,
            )
        )
        .order_by(ObservationMerge.created_at.desc(), ObservationMerge.id)
    ).all()
    return _merge_records(session, list(records))


@router.post("/merges/{merge_id}/reverse")
def unmerge(merge_id: uuid.UUID, access: AsAnalyst, session: DbSession) -> MergeRecordOut:
    """Reverse a Merge: restore the absorbed Observation and everything that moved."""
    record = session.scalar(
        sa.select(ObservationMerge).where(
            ObservationMerge.id == merge_id, ObservationMerge.incident_id == access.incident.id
        )
    )
    if record is None:
        raise HTTPException(404, "Merge not found")
    reverse_merge(session, access.incident, record)
    session.commit()
    return _merge_records(session, [record])[0]
