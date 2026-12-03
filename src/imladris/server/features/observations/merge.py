import uuid
from collections.abc import Callable
from dataclasses import dataclass
from typing import Any

import sqlalchemy as sa
from fastapi import HTTPException
from pydantic import TypeAdapter, ValidationError
from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.auth import Principal
from imladris.server.codes import next_code
from imladris.server.features.citations.models import Citation, ClaimType, Stance
from imladris.server.features.citations.service import add_citation
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import ensure_key_free
from imladris.server.features.observations.models import (
    Kind,
    Observation,
    ObservationMerge,
    Relationship,
)
from imladris.server.features.observations.schemas import (
    KIND_MODELS,
    FieldState,
    MergeFieldOut,
    MergeIn,
    MergeMoveOut,
    ObservationIn,
    Resolution,
)
from imladris.server.features.reference_data.models import ReferenceLink, SourceType
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState
from imladris.server.features.verdicts.models import Verdict


@dataclass(frozen=True)
class Participant:
    """A record type that moves from the absorbed Observation to the survivor.

    `move` returns JSON that `restore` later uses to undo exactly what moved. Later features
    (Events, Verdicts) append to PARTICIPANTS.
    """

    name: str
    label: str
    kinds: frozenset[Kind] | None
    count: Callable[[Session, Observation, Observation], int]
    move: Callable[[Session, Observation, Observation], Any]
    restore: Callable[[Session, Observation, Any], None]


def _touching(session: Session, absorbed: Observation) -> list[Relationship]:
    return list(
        session.scalars(
            sa.select(Relationship)
            .where(
                Relationship.deleted_at.is_(None),
                sa.or_(
                    Relationship.source_id == absorbed.id, Relationship.target_id == absorbed.id
                ),
            )
            .order_by(Relationship.code)
        )
    )


ProposedSource = Callable[[Session, Observation, Observation], list[tuple[str, Principal]]]
PROPOSED_SOURCES: list[ProposedSource] = []


def proposed_moves(
    session: Session, absorbed: Observation, survivor: Observation
) -> list[tuple[str, Principal]]:
    """Proposed claims a Merge would carry across; participants add theirs to PROPOSED_SOURCES."""
    return [
        *_proposed_relationships(session, absorbed, survivor),
        *(m for source in PROPOSED_SOURCES for m in source(session, absorbed, survivor)),
    ]


def _proposed_relationships(
    session: Session, absorbed: Observation, survivor: Observation
) -> list[tuple[str, Principal]]:
    moving = [r for r in _touching(session, absorbed) if not _joins_pair(r, absorbed, survivor)]
    proposed = set(
        session.scalars(
            sa.select(ClaimReview.claim_id).where(
                ClaimReview.claim_kind == ReviewKind.RELATIONSHIP,
                ClaimReview.claim_id.in_([r.id for r in moving]),
                ClaimReview.state == ReviewState.PROPOSED,
                ClaimReview.deleted_at.is_(None),
            )
        )
    )
    return [(r.code, session.get_one(Principal, r.created_by)) for r in moving if r.id in proposed]


def _joins_pair(rel: Relationship, absorbed: Observation, survivor: Observation) -> bool:
    return {rel.source_id, rel.target_id} == {absorbed.id, survivor.id}


def _count_relationships(session: Session, absorbed: Observation, survivor: Observation) -> int:
    return sum(not _joins_pair(r, absorbed, survivor) for r in _touching(session, absorbed))


def _count_citations(session: Session, absorbed: Observation, survivor: Observation) -> int:
    ids = [r.id for r in _touching(session, absorbed) if not _joins_pair(r, absorbed, survivor)]
    return (
        session.scalar(
            sa.select(sa.func.count())
            .select_from(Citation)
            .where(
                Citation.claim_type == ClaimType.RELATIONSHIP,
                Citation.claim_id.in_(ids),
                Citation.deleted_at.is_(None),
            )
        )
        or 0
    )


def _move_relationships(session: Session, absorbed: Observation, survivor: Observation) -> Any:
    moved: list[dict[str, str]] = []
    dropped: list[str] = []
    for rel in _touching(session, absorbed):
        if _joins_pair(rel, absorbed, survivor):
            rel.soft_delete()
            dropped.append(str(rel.id))
            continue
        end = "source" if rel.source_id == absorbed.id else "target"
        setattr(rel, f"{end}_id", survivor.id)
        moved.append({"id": str(rel.id), "end": end})
    return {"moved": moved, "dropped": dropped}


def _restore_relationships(session: Session, absorbed: Observation, stored: Any) -> None:
    for item in stored["moved"]:
        rel = session.get_one(Relationship, uuid.UUID(item["id"]))
        setattr(rel, f"{item['end']}_id", absorbed.id)
    for rid in stored["dropped"]:
        rel = session.get_one(Relationship, uuid.UUID(rid))
        rel.deleted_at = None
        rel.deleted_by = None


def _referrers(session: Session, absorbed: Observation) -> list[Observation]:
    return list(
        session.scalars(
            sa.select(Observation)
            .where(
                Observation.incident_id == absorbed.incident_id,
                Observation.deleted_at.is_(None),
                Observation.merged_into_id.is_(None),
                Observation.kind.in_([Kind.SERVICE, Kind.FILE]),
                Observation.attributes["host"].as_string() == absorbed.code,
            )
            .order_by(Observation.code)
        )
    )


def _count_references(session: Session, absorbed: Observation, survivor: Observation) -> int:
    return len(_referrers(session, absorbed))


def _redirect(session: Session, observation: Observation, host: str) -> None:
    incident = session.get_one(Incident, observation.incident_id)
    _apply(session, incident, observation, {**observation.attributes, "host": host})


def _move_references(session: Session, absorbed: Observation, survivor: Observation) -> Any:
    moved = _referrers(session, absorbed)
    for observation in moved:
        _redirect(session, observation, survivor.code)
    return [str(o.id) for o in moved]


def _restore_references(session: Session, absorbed: Observation, stored: Any) -> None:
    for oid in stored:
        observation = session.get_one(Observation, uuid.UUID(oid))
        _redirect(session, observation, absorbed.code)


def _exposures(session: Session, absorbed: Observation) -> list[Observation]:
    return list(
        session.scalars(
            sa.select(Observation)
            .where(
                Observation.incident_id == absorbed.incident_id,
                Observation.deleted_at.is_(None),
                Observation.merged_into_id.is_(None),
                Observation.kind == Kind.EXPOSURE,
                Observation.attributes["target"].as_string() == absorbed.code,
            )
            .order_by(Observation.code)
        )
    )


def _count_exposures(session: Session, absorbed: Observation, survivor: Observation) -> int:
    return len(_exposures(session, absorbed))


def _retarget(session: Session, exposure: Observation, target: str) -> None:
    incident = session.get_one(Incident, exposure.incident_id)
    _apply(session, incident, exposure, {**exposure.attributes, "target": target})


def _move_exposures(session: Session, absorbed: Observation, survivor: Observation) -> Any:
    moved = _exposures(session, absorbed)
    for exposure in moved:
        _retarget(session, exposure, survivor.code)
    return [str(o.id) for o in moved]


def _restore_exposures(session: Session, absorbed: Observation, stored: Any) -> None:
    for oid in stored:
        _retarget(session, session.get_one(Observation, uuid.UUID(oid)), absorbed.code)


def _live_verdicts(session: Session, observation: Observation) -> list[Verdict]:
    return list(
        session.scalars(
            sa.select(Verdict)
            .where(Verdict.observation_id == observation.id, Verdict.deleted_at.is_(None))
            .order_by(Verdict.code)
        )
    )


def _count_verdicts(session: Session, absorbed: Observation, survivor: Observation) -> int:
    return len(_live_verdicts(session, absorbed))


def _move_verdicts(session: Session, absorbed: Observation, survivor: Observation) -> Any:
    moved = _live_verdicts(session, absorbed)
    for verdict in moved:
        verdict.observation_id = survivor.id
    return [str(v.id) for v in moved]


def _restore_verdicts(session: Session, absorbed: Observation, stored: Any) -> None:
    for vid in stored:
        session.get_one(Verdict, uuid.UUID(vid)).observation_id = absorbed.id


def _live_links(session: Session, observation: Observation) -> list[ReferenceLink]:
    return list(
        session.scalars(
            sa.select(ReferenceLink)
            .where(
                ReferenceLink.source_type == SourceType.OBSERVATION,
                ReferenceLink.source_id == observation.id,
                ReferenceLink.deleted_at.is_(None),
            )
            .order_by(ReferenceLink.code)
        )
    )


def _count_links(session: Session, absorbed: Observation, survivor: Observation) -> int:
    return len(_live_links(session, absorbed))


def _move_links(session: Session, absorbed: Observation, survivor: Observation) -> Any:
    have = {(x.type, x.reference_id) for x in _live_links(session, survivor)}
    moved: list[str] = []
    dropped: list[str] = []
    for link in _live_links(session, absorbed):
        if (link.type, link.reference_id) in have:
            link.soft_delete()
            dropped.append(str(link.id))
        else:
            link.source_id = survivor.id
            moved.append(str(link.id))
    return {"moved": moved, "dropped": dropped}


def _restore_links(session: Session, absorbed: Observation, stored: Any) -> None:
    for lid in stored["moved"]:
        session.get_one(ReferenceLink, uuid.UUID(lid)).source_id = absorbed.id
    for lid in stored["dropped"]:
        link = session.get_one(ReferenceLink, uuid.UUID(lid))
        link.deleted_at = None
        link.deleted_by = None


def _proposed_of(
    session: Session, kind: ReviewKind, claims: list[Verdict] | list[ReferenceLink]
) -> list[tuple[str, Principal]]:
    proposed = set(
        session.scalars(
            sa.select(ClaimReview.claim_id).where(
                ClaimReview.claim_kind == kind,
                ClaimReview.claim_id.in_([c.id for c in claims]),
                ClaimReview.state == ReviewState.PROPOSED,
                ClaimReview.deleted_at.is_(None),
            )
        )
    )
    return [(c.code, session.get_one(Principal, c.created_by)) for c in claims if c.id in proposed]


def _proposed_verdicts(
    session: Session, absorbed: Observation, survivor: Observation
) -> list[tuple[str, Principal]]:
    return _proposed_of(session, ReviewKind.VERDICT, _live_verdicts(session, absorbed))


def _proposed_links(
    session: Session, absorbed: Observation, survivor: Observation
) -> list[tuple[str, Principal]]:
    if Kind(absorbed.kind) is not Kind.THREAT_ACTOR:
        return []
    return _proposed_of(session, ReviewKind.REFERENCE_LINK, _live_links(session, absorbed))


PROPOSED_SOURCES.extend([_proposed_verdicts, _proposed_links])

PARTICIPANTS: list[Participant] = [
    Participant(
        "relationships",
        "Relationships",
        None,
        _count_relationships,
        _move_relationships,
        _restore_relationships,
    ),
    Participant(
        "references",
        "Services and Files on the Host",
        frozenset({Kind.HOST}),
        _count_references,
        _move_references,
        _restore_references,
    ),
    Participant(
        "exposures",
        "Exposures",
        frozenset({Kind.HOST, Kind.SERVICE}),
        _count_exposures,
        _move_exposures,
        _restore_exposures,
    ),
    Participant("verdicts", "Verdicts", None, _count_verdicts, _move_verdicts, _restore_verdicts),
    Participant(
        "reference_links",
        "Links to Reference Data",
        frozenset({Kind.THREAT_ACTOR}),
        _count_links,
        _move_links,
        _restore_links,
    ),
    Participant(
        "citations",
        "Citations",
        None,
        _count_citations,
        lambda session, absorbed, survivor: None,
        lambda session, absorbed, stored: None,
    ),
]


def _applicable(kind: Kind) -> list[Participant]:
    return [p for p in PARTICIPANTS if p.kinds is None or kind in p.kinds]


def moves(session: Session, absorbed: Observation, survivor: Observation) -> list[MergeMoveOut]:
    return [
        MergeMoveOut(name=p.name, label=p.label, count=p.count(session, absorbed, survivor))
        for p in _applicable(Kind(absorbed.kind))
    ]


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


def _resolve(
    survivor: Observation, absorbed: Observation, resolutions: dict[str, Resolution]
) -> tuple[dict[str, Any], dict[str, dict[str, Any]]]:
    rows = {r.field: r for r in compare(survivor, absorbed)}
    unknown = sorted(set(resolutions) - {f for f, r in rows.items() if r.state == "conflict"})
    if unknown:
        raise HTTPException(422, f"Nothing to resolve for {', '.join(unknown)}")
    unresolved = sorted(
        f for f, r in rows.items() if r.state == "conflict" and f not in resolutions
    )
    if unresolved:
        raise HTTPException(422, f"Choose which value to keep for {', '.join(unresolved)}")
    merged = dict(survivor.attributes)
    for field, row in rows.items():
        match row.state:
            case FieldState.ABSORBED_ONLY:
                merged[field] = row.absorbed
            case FieldState.CONFLICT:
                choice = resolutions[field]
                if choice == Resolution.ABSORBED:
                    merged[field] = row.absorbed
                elif choice == Resolution.BOTH:
                    if not isinstance(row.survivor, str) or not isinstance(row.absorbed, str):
                        raise HTTPException(422, f"{field} cannot keep both values")
                    merged[field] = f"{row.survivor}; {row.absorbed}"
            case _:
                pass
    changed = {
        f: {"from": survivor.attributes.get(f), "to": v}
        for f, v in merged.items()
        if v != survivor.attributes.get(f)
    }
    return merged, changed


def _apply(
    session: Session, incident: Incident, observation: Observation, attrs: dict[str, Any]
) -> None:
    kind = Kind(observation.kind)
    try:
        parsed = TypeAdapter(ObservationIn).validate_python({**attrs, "kind": kind})
    except ValidationError as exc:
        raise HTTPException(422, exc.errors(include_url=False, include_context=False)) from exc
    ensure_key_free(session, incident, kind, parsed.natural_key(), other_than=observation.id)
    observation.natural_key = parsed.natural_key()
    observation.name = parsed.display()
    observation.attributes = parsed.model_dump(mode="json", exclude={"kind"})


def preview_fields(survivor: Observation, absorbed: Observation) -> list[MergeFieldOut]:
    if survivor.kind != absorbed.kind or survivor.id == absorbed.id:
        raise HTTPException(422, "Only two different Observations of the same kind can merge")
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
        raise HTTPException(422, "A duplicate-of Citation must support the claim")
    merged_attrs, changed = _resolve(survivor, absorbed, body.resolutions)

    absorbed.merged_into_id = survivor.id
    session.flush()
    _apply(session, incident, survivor, merged_attrs)
    stored = {p.name: p.move(session, absorbed, survivor) for p in _applicable(Kind(absorbed.kind))}

    duplicate = Relationship(
        incident_id=incident.id,
        code=next_code(session, "RL", incident_id=incident.id),
        type="duplicate-of",
        source_id=absorbed.id,
        target_id=survivor.id,
    )
    session.add(duplicate)
    session.flush()
    for cite in body.citations:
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


def reverse_merge(
    session: Session, incident: Incident, record: ObservationMerge, principal: Principal
) -> None:
    if record.reversed_at is not None:
        raise HTTPException(409, "This Merge has already been reversed")
    survivor = session.get_one(Observation, record.survivor_id)
    absorbed = session.get_one(Observation, record.absorbed_id)
    if survivor.merged_into_id is not None:
        raise HTTPException(409, "Reverse the later Merge of the surviving record first")

    for p in _applicable(Kind(absorbed.kind)):
        p.restore(session, absorbed, record.moved[p.name])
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

    attrs = dict(survivor.attributes)
    for field, change in record.changed.items():
        if attrs.get(field) == change["to"]:
            attrs[field] = change["from"]
    _apply(session, incident, survivor, attrs)
    session.flush()
    ensure_key_free(
        session, incident, Kind(absorbed.kind), absorbed.natural_key, other_than=absorbed.id
    )
    absorbed.merged_into_id = None
    record.reversed_at = utcnow()
    record.reversed_by = principal.id
