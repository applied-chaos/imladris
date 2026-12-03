"""Reading Imports: counts, record lists, Review State and who depends on them."""

import uuid
from collections import Counter, defaultdict
from collections.abc import Collection
from dataclasses import dataclass

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.auth import AgentToken, Principal, PrincipalKind
from imladris.server.features.events.models import ClockSkew, Event
from imladris.server.features.findings.models import Finding
from imladris.server.features.findings.schemas import NodeKey
from imladris.server.features.imports.kinds import KINDS
from imladris.server.features.imports.models import (
    DUPLICATE_PREFIX,
    ImportBatch,
    ImportRecord,
    Outcome,
    RecordType,
)
from imladris.server.features.imports.schemas import (
    Duplicate,
    ImportDetail,
    ImportRecordOut,
    ImportSummary,
    ReviewCounts,
    SourceImport,
    TypeCount,
    WarningGroup,
)
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.reference_data.models import ReferenceItem, ReferenceLink
from imladris.server.features.review.models import ReviewKind, ReviewState
from imladris.server.features.review.states import claim_states
from imladris.server.features.verdicts.models import Verdict

ORDER = [
    RecordType.OBSERVATION,
    RecordType.CLOCK_SKEW,
    RecordType.EVENT,
    RecordType.RELATIONSHIP,
    RecordType.REFERENCE_LINK,
    RecordType.FINDING,
    RecordType.VERDICT,
]


def review_kind(row: ImportRecord) -> ReviewKind:
    kind = KINDS[row.record_type].review_kind
    if kind is None:
        raise ValueError(f"{row.record_type} is not a claim")
    return kind


def node_key(row: ImportRecord) -> NodeKey:
    """The claim's key in the support graph; Observations and Clock Skews are not claims."""
    kind = KINDS[row.record_type].node_kind
    if kind is None:
        raise ValueError(f"{row.record_type} is not a claim")
    return (kind, row.record_id)


def records_of(session: Session, batch_ids: Collection[uuid.UUID]) -> list[ImportRecord]:
    return list(
        session.scalars(
            sa.select(ImportRecord)
            .where(ImportRecord.import_id.in_(batch_ids))
            .order_by(ImportRecord.created_at, ImportRecord.code)
        )
    )


def review_states(
    session: Session, rows: list[ImportRecord]
) -> dict[uuid.UUID, ReviewState | None]:
    """Review State per record id; None for Observations and Clock Skews, which are not claims."""
    out: dict[uuid.UUID, ReviewState | None] = {
        r.record_id: None for r in rows if KINDS[r.record_type].review_kind is None
    }
    for type_, kind in KINDS.items():
        ids = {r.record_id for r in rows if r.record_type is type_}
        if ids and kind.review_kind is not None:
            out.update(claim_states(session, kind.review_kind, ids))
    return out


def tombstoned(session: Session, rows: list[ImportRecord]) -> set[uuid.UUID]:
    gone: set[uuid.UUID] = set()
    for type_, kind in KINDS.items():
        ids = {r.record_id for r in rows if r.record_type is type_}
        if ids:
            model = kind.model
            key = sa.inspect(model).primary_key[0]
            gone.update(
                session.scalars(sa.select(key).where(key.in_(ids), model.deleted_at.is_not(None)))
            )
    return gone


def describe(session: Session, rows: list[ImportRecord]) -> dict[uuid.UUID, str]:
    """One line per record, for the Records table."""
    ids = {t: {r.record_id for r in rows if r.record_type is t} for t in RecordType}
    text: dict[uuid.UUID, str] = {}
    names: dict[uuid.UUID, tuple[str, str]] = {}
    wanted = set(ids[RecordType.OBSERVATION])
    relationships = (
        list(
            session.scalars(
                sa.select(Relationship).where(Relationship.id.in_(ids[RecordType.RELATIONSHIP]))
            )
        )
        if ids[RecordType.RELATIONSHIP]
        else []
    )
    verdicts = (
        list(session.scalars(sa.select(Verdict).where(Verdict.id.in_(ids[RecordType.VERDICT]))))
        if ids[RecordType.VERDICT]
        else []
    )
    wanted |= {i for r in relationships for i in (r.source_id, r.target_id)}
    wanted |= {v.observation_id for v in verdicts}
    if wanted:
        names = {
            o.id: (o.code, o.name)
            for o in session.scalars(sa.select(Observation).where(Observation.id.in_(wanted)))
        }
    for o_id in ids[RecordType.OBSERVATION]:
        text[o_id] = names[o_id][1]
    for r in relationships:
        text[r.id] = f"{names[r.source_id][0]} {r.type} {names[r.target_id][0]}"
    for v in verdicts:
        text[v.id] = f"{names[v.observation_id][1]} is {v.verdict}"
    if ids[RecordType.CLOCK_SKEW]:
        text.update(
            {
                skew.id: f"{host} {skew.offset_seconds:+d} s"
                for skew, host in session.execute(
                    sa.select(ClockSkew, Observation.name)
                    .join(Observation, Observation.id == ClockSkew.host_id)
                    .where(ClockSkew.id.in_(ids[RecordType.CLOCK_SKEW]))
                )
            }
        )
    if ids[RecordType.REFERENCE_LINK]:
        text.update(
            {
                link.id: f"{link.type} {name}"
                for link, name in session.execute(
                    sa.select(ReferenceLink, ReferenceItem.name)
                    .join(ReferenceItem, ReferenceItem.id == ReferenceLink.reference_id)
                    .where(ReferenceLink.id.in_(ids[RecordType.REFERENCE_LINK]))
                )
            }
        )
    if ids[RecordType.EVENT]:
        text.update(
            session.execute(
                sa.select(Event.id, Event.description).where(Event.id.in_(ids[RecordType.EVENT]))
            ).all()
        )
    if ids[RecordType.FINDING]:
        text.update(
            session.execute(
                sa.select(Finding.id, Finding.statement).where(
                    Finding.id.in_(ids[RecordType.FINDING])
                )
            ).all()
        )
    return text


def record_out(
    row: ImportRecord,
    text: dict[uuid.UUID, str],
    states: dict[uuid.UUID, ReviewState | None],
    gone: set[uuid.UUID],
) -> ImportRecordOut:
    return ImportRecordOut(
        code=row.code,
        type=row.record_type,
        record=text.get(row.record_id, ""),
        outcome=row.outcome,
        warnings=list(row.warnings),
        review_state=states.get(row.record_id),
        tombstoned=row.record_id in gone,
    )


def people_of(
    session: Session, ids: set[uuid.UUID]
) -> dict[uuid.UUID, tuple[str, PrincipalKind, str | None]]:
    found = {
        p.id: (p.username, p.kind)
        for p in session.scalars(sa.select(Principal).where(Principal.id.in_(ids)))
    }
    issuers = dict(
        session.execute(
            sa.select(AgentToken.principal_id, Principal.username)
            .join(Principal, Principal.id == AgentToken.created_by)
            .where(AgentToken.principal_id.in_(ids))
            .order_by(AgentToken.created_at)
        ).all()
    )
    return {i: (name, kind, issuers.get(i)) for i, (name, kind) in found.items()}


@dataclass(frozen=True)
class _Tally:
    created: int
    matched: int
    review: ReviewCounts | None


def _tally(rows: list[ImportRecord], states: dict[uuid.UUID, ReviewState | None]) -> _Tally:
    created = [r for r in rows if r.outcome is Outcome.CREATED]
    review = Counter(states[r.record_id] for r in created)
    claims = KINDS[rows[0].record_type].review_kind is not None
    return _Tally(
        created=len(created),
        matched=len(rows) - len(created),
        review=ReviewCounts(
            proposed=review[ReviewState.PROPOSED],
            accepted=review[ReviewState.ACCEPTED],
            rejected=review[ReviewState.REJECTED],
        )
        if claims
        else None,
    )


def summaries(session: Session, batches: list[ImportBatch]) -> list[ImportDetail]:
    if not batches:
        return []
    rows = records_of(session, [b.id for b in batches])
    states = review_states(session, rows)
    by_batch: dict[uuid.UUID, list[ImportRecord]] = defaultdict(list)
    for r in rows:
        by_batch[r.import_id].append(r)
    people = people_of(
        session,
        {b.created_by for b in batches} | {b.rolled_back_by for b in batches if b.rolled_back_by},
    )
    out: list[ImportDetail] = []
    for b in batches:
        mine = by_batch[b.id]
        counts: list[TypeCount] = []
        for t in ORDER:
            of_type = [r for r in mine if r.record_type is t]
            if not of_type:
                continue
            tally = _tally(of_type, states)
            counts.append(
                TypeCount(
                    type=t,
                    records=len(of_type),
                    created=tally.created,
                    matched=tally.matched,
                    review=tally.review,
                )
            )
        warned: Counter[tuple[str, RecordType]] = Counter(
            (w, r.record_type)
            for r in mine
            for w in r.warnings
            if not w.startswith(DUPLICATE_PREFIX)
        )
        twins = [
            (r, w.removeprefix(DUPLICATE_PREFIX))
            for r in mine
            for w in r.warnings
            if w.startswith(DUPLICATE_PREFIX)
        ]
        values = describe(session, [r for r, _ in twins])
        author, kind, issuer = people[b.created_by]
        proposed = any(
            states[r.record_id] is ReviewState.PROPOSED
            for r in mine
            if r.outcome is Outcome.CREATED
        )
        out.append(
            ImportDetail(
                code=b.code,
                source=b.source,
                bundle_version=b.bundle_version,
                sha256=b.bundle_sha256,
                author=author,
                author_kind=kind,
                author_issuer=issuer if kind is PrincipalKind.AGENT else None,
                received_at=b.created_at,
                review_state=ReviewState.PROPOSED if proposed else ReviewState.ACCEPTED,
                records=len(mine),
                created=sum(c.created for c in counts),
                matched=sum(c.matched for c in counts),
                warnings=sum(warned.values()) + len(twins),
                rolled_back_at=b.rolled_back_at,
                rolled_back_by=people[b.rolled_back_by][0] if b.rolled_back_by else None,
                counts=counts,
                duplicates=[
                    Duplicate(code=r.code, of=of, value=values.get(r.record_id, ""))
                    for r, of in twins
                ],
                validation_warnings=[
                    WarningGroup(message=m, count=n, type=t) for (m, t), n in sorted(warned.items())
                ],
            )
        )
    return out


def as_summary(detail: ImportDetail) -> ImportSummary:
    return ImportSummary.model_validate(
        detail.model_dump(exclude={"counts", "validation_warnings"})
    )


def import_codes(session: Session, incident: Incident) -> dict[tuple[str, uuid.UUID], str]:
    """(record type, record id) -> code of the Import that created it, for every created record
    of a live Import; the review queue shows this in its Import column."""
    return {
        (record_type.value, record_id): code
        for record_type, record_id, code in session.execute(
            sa.select(ImportRecord.record_type, ImportRecord.record_id, ImportBatch.code)
            .join(ImportBatch, ImportBatch.id == ImportRecord.import_id)
            .where(
                ImportRecord.incident_id == incident.id,
                ImportRecord.outcome == Outcome.CREATED,
                ImportBatch.deleted_at.is_(None),
            )
        )
    }


def source_imports(
    session: Session, incident_id: uuid.UUID, observation_ids: Collection[uuid.UUID]
) -> dict[uuid.UUID, SourceImport]:
    """The Import that created each Observation, if any."""
    found = session.execute(
        sa.select(ImportRecord.record_id, ImportBatch)
        .join(ImportBatch, ImportBatch.id == ImportRecord.import_id)
        .where(
            ImportRecord.incident_id == incident_id,
            ImportRecord.record_type == RecordType.OBSERVATION,
            ImportRecord.outcome == Outcome.CREATED,
            ImportRecord.record_id.in_(observation_ids),
        )
    ).all()
    if not found:
        return {}
    details = {d.code: d for d in summaries(session, [b for _, b in found])}
    return {
        oid: SourceImport(
            code=b.code,
            author=details[b.code].author,
            author_kind=details[b.code].author_kind,
            review_state=details[b.code].review_state,
        )
        for oid, b in found
    }
