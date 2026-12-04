import uuid
from typing import assert_never

import sqlalchemy as sa
from fastapi import HTTPException, status
from pydantic import TypeAdapter, ValidationError
from sqlalchemy.orm import Session

from imladris.server.audit import AuditError, current_author, utcnow
from imladris.server.codes import next_code
from imladris.server.features.citations.models import Citation, ClaimType, Stance
from imladris.server.features.citations.schemas import CitationIn
from imladris.server.features.citations.service import add_citation
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import ensure_key_free
from imladris.server.features.observations.merge_parts.proposals import proposed_among
from imladris.server.features.observations.merge_registry import (
    MergePair,
    ProposedClaims,
    applicable,
)
from imladris.server.features.observations.models import (
    Kind,
    Observation,
    ObservationMerge,
    Relationship,
)
from imladris.server.features.observations.schemas import (
    KIND_MODELS,
    FieldState,
    MergeCollisionOut,
    MergeFieldOut,
    MergeIn,
    MergeMoveOut,
    ObservationIn,
    Resolution,
)
from imladris.server.features.review.models import ReviewKind


def moves(pair: MergePair) -> list[MergeMoveOut]:
    return [
        MergeMoveOut(
            name=p.name,
            label=p.label,
            count=p.count(pair),
            collisions=[MergeCollisionOut(absorbed=a, survivor=s) for a, s in p.collisions(pair)],
        )
        for p in applicable(Kind(pair.absorbed.kind))
    ]


def proposed_moves(pair: MergePair) -> ProposedClaims:
    """Proposed claims whose content ends up on the survivor, the absorbed Observation included."""
    own = proposed_among(pair.session, ReviewKind.OBSERVATION, [pair.absorbed])
    return own + [m for p in applicable(Kind(pair.absorbed.kind)) for m in p.proposed(pair)]


def _empty(value: object) -> bool:
    return value is None or value == ""


def _fields(kind: Kind) -> list[str]:
    return [f for f in KIND_MODELS[kind].model_fields if f != "kind"]


def compare(survivor: Observation, absorbed: Observation) -> list[MergeFieldOut]:
    rows: list[MergeFieldOut] = []
    for field in _fields(Kind(survivor.kind)):
        s, a = survivor.attributes.get(field), absorbed.attributes.get(field)
        if _empty(s) and _empty(a):
            continue
        if _empty(a):
            state = FieldState.SURVIVOR_ONLY
        elif _empty(s):
            state = FieldState.ABSORBED_ONLY
        else:
            state = FieldState.IDENTICAL if s == a else FieldState.CONFLICT
        rows.append(MergeFieldOut(field=field, survivor=s, absorbed=a, state=state))
    return rows


def keep_survivor(survivor: Observation, absorbed: Observation) -> dict[str, Resolution]:
    return {
        r.field: Resolution.SURVIVOR
        for r in compare(survivor, absorbed)
        if r.state is FieldState.CONFLICT
    }


def _choose(field: str, row: MergeFieldOut, choice: Resolution) -> object:
    match choice:
        case Resolution.SURVIVOR:
            return row.survivor
        case Resolution.ABSORBED:
            return row.absorbed
        case Resolution.BOTH:
            if not isinstance(row.survivor, str) or not isinstance(row.absorbed, str):
                raise HTTPException(
                    status.HTTP_422_UNPROCESSABLE_CONTENT, f"{field} cannot keep both values"
                )
            return f"{row.survivor}; {row.absorbed}"
        case unreachable:
            assert_never(unreachable)


def _resolve(
    survivor: Observation, absorbed: Observation, resolutions: dict[str, Resolution]
) -> tuple[dict[str, object], dict[str, dict[str, object]]]:
    rows = {r.field: r for r in compare(survivor, absorbed)}
    conflicts = {f for f, r in rows.items() if r.state is FieldState.CONFLICT}
    unknown = sorted(set(resolutions) - conflicts)
    if unknown:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"Nothing to resolve for {', '.join(unknown)}"
        )
    unresolved = sorted(conflicts - set(resolutions))
    if unresolved:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            f"Choose which value to keep for {', '.join(unresolved)}",
        )
    merged: dict[str, object] = dict(survivor.attributes)
    for field, row in rows.items():
        match row.state:
            case FieldState.ABSORBED_ONLY:
                merged[field] = row.absorbed
            case FieldState.CONFLICT:
                merged[field] = _choose(field, row, resolutions[field])
            case FieldState.IDENTICAL | FieldState.SURVIVOR_ONLY:
                pass
            case unreachable:
                assert_never(unreachable)
    changed = {
        f: {"from": survivor.attributes.get(f), "to": v}
        for f, v in merged.items()
        if v != survivor.attributes.get(f)
    }
    return merged, changed


def parse_attributes(kind: Kind, attrs: dict[str, object]) -> ObservationIn:
    try:
        return TypeAdapter(ObservationIn).validate_python({**attrs, "kind": kind})
    except ValidationError as exc:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            exc.errors(include_url=False, include_context=False),
        ) from exc


def apply_attributes(
    session: Session, incident: Incident, observation: Observation, attrs: dict[str, object]
) -> None:
    kind = Kind(observation.kind)
    parsed = parse_attributes(kind, attrs)
    ensure_key_free(session, incident, kind, parsed.natural_key(), other_than=observation.id)
    observation.natural_key = parsed.natural_key()
    observation.name = parsed.display()
    observation.attributes = parsed.model_dump(mode="json", exclude={"kind"})


def preview_fields(survivor: Observation, absorbed: Observation) -> list[MergeFieldOut]:
    if survivor.kind != absorbed.kind or survivor.id == absorbed.id:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            "Only two different Observations of the same kind can merge",
        )
    return compare(survivor, absorbed)


def perform_merge(
    session: Session,
    incident: Incident,
    absorbed: Observation,
    survivor: Observation,
    body: MergeIn,
) -> tuple[ObservationMerge, Relationship]:
    preview_fields(survivor, absorbed)
    if any(c.stance != Stance.SUPPORTS for c in body.citations):
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, "A duplicate-of Citation must support the claim"
        )
    return merge_into(session, incident, absorbed, survivor, body.resolutions, body.citations)


def merge_into(
    session: Session,
    incident: Incident,
    absorbed: Observation,
    survivor: Observation,
    resolutions: dict[str, Resolution],
    citations: list[CitationIn],
) -> tuple[ObservationMerge, Relationship]:
    merged_attrs, changed = _resolve(survivor, absorbed, resolutions)

    absorbed.merged_into_id = survivor.id
    session.flush()
    apply_attributes(session, incident, survivor, merged_attrs)
    pair = MergePair(session, incident, absorbed, survivor, citations)
    stored = {p.name: p.move(pair) for p in applicable(Kind(absorbed.kind))}

    duplicate = Relationship(
        incident_id=incident.id,
        code=next_code(session, "RL", incident_id=incident.id),
        type="duplicate-of",
        source_id=absorbed.id,
        target_id=survivor.id,
    )
    session.add(duplicate)
    session.flush()
    for cite in citations:
        add_citation(session, incident, ClaimType.RELATIONSHIP, duplicate.id, cite)
    record = ObservationMerge(
        incident_id=incident.id,
        survivor_id=survivor.id,
        absorbed_id=absorbed.id,
        duplicate_of_id=duplicate.id,
        changed=changed,
        moved=stored,
    )
    session.add(record)
    session.flush()
    return record, duplicate


def reverse_merge(session: Session, incident: Incident, record: ObservationMerge) -> None:
    if record.reversed_at is not None:
        raise HTTPException(status.HTTP_409_CONFLICT, "This Merge has already been reversed")
    survivor = session.get_one(Observation, record.survivor_id)
    absorbed = session.get_one(Observation, record.absorbed_id)
    if survivor.merged_into_id is not None:
        raise HTTPException(
            status.HTTP_409_CONFLICT, "Reverse the later Merge of the surviving record first"
        )

    pair = MergePair(session, incident, absorbed, survivor)
    for p in reversed(applicable(Kind(absorbed.kind))):
        stored = record.moved.get(p.name)
        if stored is not None:
            p.restore(pair, stored)
    duplicate = session.get_one(Relationship, record.duplicate_of_id)
    duplicate.soft_delete()
    for citation in session.scalars(
        sa.select(Citation).where(
            Citation.claim_type == ClaimType.RELATIONSHIP,
            Citation.claim_id == duplicate.id,
            Citation.deleted_at.is_(None),
        )
    ):
        citation.soft_delete()

    attrs: dict[str, object] = dict(survivor.attributes)
    for field, change in record.changed.items():
        if attrs.get(field) == change["to"]:
            attrs[field] = change["from"]
    apply_attributes(session, incident, survivor, attrs)
    session.flush()
    ensure_key_free(
        session, incident, Kind(absorbed.kind), absorbed.natural_key, other_than=absorbed.id
    )
    absorbed.merged_into_id = None
    record.reversed_at = utcnow()
    record.reversed_by = _author(session)


def _author(session: Session) -> uuid.UUID:
    author = current_author(session)
    if author is None:
        raise AuditError("A Merge can only be reversed by an Author")
    return author
