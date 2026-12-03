"""Rolling an Import back: its created records become tombstones (soft deletes sharing one
timestamp) along with what hangs off them, so a record can be restored on its own later."""

import uuid
from collections import defaultdict
from datetime import datetime

import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.audit import Record
from imladris.server.auth import Principal
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.events.models import ClockSkew, EventLink
from imladris.server.features.findings.models import Finding, FindingLink, LinkTarget
from imladris.server.features.imports.kinds import KINDS
from imladris.server.features.imports.models import ImportBatch, ImportRecord, Outcome, RecordType
from imladris.server.features.imports.schemas import Dependent
from imladris.server.features.imports.service import people_of, records_of
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import ensure_key_free
from imladris.server.features.observations.models import Kind, Observation, Relationship
from imladris.server.features.reference_data.models import ReferenceLink, SourceType
from imladris.server.features.verdicts.models import Verdict

EFFECT = "cited record tombstoned"


def created(rows: list[ImportRecord]) -> list[ImportRecord]:
    return [r for r in rows if r.outcome is Outcome.CREATED]


def _children(session: Session, type_: RecordType, record_id: uuid.UUID) -> list[Record]:
    """Rows that exist only for one record and go and come back with it."""
    found: list[Record] = list(
        session.scalars(
            sa.select(Citation).where(
                Citation.claim_type == KINDS[type_].claim_type, Citation.claim_id == record_id
            )
        )
    )
    if type_ is RecordType.EVENT:
        found += session.scalars(sa.select(EventLink).where(EventLink.event_id == record_id))
        links = list(
            session.scalars(
                sa.select(ReferenceLink).where(
                    ReferenceLink.source_type == SourceType.EVENT,
                    ReferenceLink.source_id == record_id,
                )
            )
        )
        found += links
        if links:
            found += session.scalars(
                sa.select(Citation).where(
                    Citation.claim_type == ClaimType.REFERENCE_LINK,
                    Citation.claim_id.in_([x.id for x in links]),
                )
            )
    if type_ is RecordType.FINDING:
        found += session.scalars(sa.select(FindingLink).where(FindingLink.finding_id == record_id))
    return found


def _added(session: Session, row: ImportRecord) -> list[Record]:
    """Citations and links the Import added to a record it matched."""
    ids = [uuid.UUID(i) for i in row.added]
    return [
        *session.scalars(sa.select(Citation).where(Citation.id.in_(ids))),
        *session.scalars(sa.select(FindingLink).where(FindingLink.id.in_(ids))),
    ]


def tombstone(session: Session, batch: ImportBatch, rows: list[ImportRecord], at: datetime) -> None:
    for row in created(rows):
        record = session.get_one(KINDS[row.record_type].model, row.record_id)
        if record.deleted_at is None:
            record.deleted_at = at
        for child in _children(session, row.record_type, row.record_id):
            if child.deleted_at is None:
                child.deleted_at = at
    for row in rows:
        for child in _added(session, row):
            if child.deleted_at is None:
                child.deleted_at = at


def restore(
    session: Session, incident: Incident, rolled_back_at: datetime, row: ImportRecord
) -> None:
    record = session.get_one(KINDS[row.record_type].model, row.record_id)
    if record.deleted_at is None:
        raise HTTPException(status.HTTP_409_CONFLICT, f"{row.code} is not rolled back")
    if isinstance(record, Observation):
        ensure_key_free(session, incident, Kind(record.kind), record.natural_key)
    gone = {
        o.code
        for o in session.scalars(
            sa.select(Observation).where(
                Observation.id.in_(_endpoints(session, row)), Observation.deleted_at.is_not(None)
            )
        )
    }
    if gone:
        raise HTTPException(status.HTTP_409_CONFLICT, f"Restore {', '.join(sorted(gone))} first")
    record.deleted_at = None
    record.deleted_by = None
    for child in _children(session, row.record_type, row.record_id):
        if child.deleted_at == rolled_back_at:
            child.deleted_at = None
            child.deleted_by = None


def _endpoints(session: Session, row: ImportRecord) -> list[uuid.UUID]:
    """Observations a record needs live before it can come back."""
    if row.record_type is RecordType.RELATIONSHIP:
        rel = session.get_one(Relationship, row.record_id)
        return [rel.source_id, rel.target_id]
    if row.record_type is RecordType.VERDICT:
        return [session.get_one(Verdict, row.record_id).observation_id]
    if row.record_type is RecordType.CLOCK_SKEW:
        return [session.get_one(ClockSkew, row.record_id).host_id]
    return []


def dependents(session: Session, incident: Incident, rows: list[ImportRecord]) -> list[Dependent]:
    """Live claims outside the Import that point at its created records. They stay, flagged."""
    mine = created(rows)
    ids: dict[RecordType, set[uuid.UUID]] = defaultdict(set)
    codes: dict[uuid.UUID, str] = {}
    for r in mine:
        ids[r.record_type].add(r.record_id)
        codes[r.record_id] = r.code
    found: list[tuple[str, str, uuid.UUID, str, str]] = []

    if ids[RecordType.OBSERVATION]:
        o_ids = ids[RecordType.OBSERVATION]
        for rel in session.scalars(
            sa.select(Relationship).where(
                Relationship.incident_id == incident.id,
                Relationship.deleted_at.is_(None),
                Relationship.id.not_in(ids[RecordType.RELATIONSHIP]),
                sa.or_(Relationship.source_id.in_(o_ids), Relationship.target_id.in_(o_ids)),
            )
        ):
            hit = rel.source_id if rel.source_id in o_ids else rel.target_id
            found.append((rel.code, "relationship", rel.created_by, codes[hit], EFFECT))
        for ver in session.scalars(
            sa.select(Verdict).where(
                Verdict.incident_id == incident.id,
                Verdict.deleted_at.is_(None),
                Verdict.id.not_in(ids[RecordType.VERDICT]),
                Verdict.observation_id.in_(o_ids),
            )
        ):
            found.append((ver.code, "verdict", ver.created_by, codes[ver.observation_id], EFFECT))
    targets = {
        LinkTarget.RELATIONSHIP: ids[RecordType.RELATIONSHIP],
        LinkTarget.EVENT: ids[RecordType.EVENT],
        LinkTarget.FINDING: ids[RecordType.FINDING],
    }
    for target_type, wanted in targets.items():
        if not wanted:
            continue
        for link, finding in session.execute(
            sa.select(FindingLink, Finding)
            .join(Finding, Finding.id == FindingLink.finding_id)
            .where(
                FindingLink.incident_id == incident.id,
                FindingLink.deleted_at.is_(None),
                FindingLink.target_type == target_type,
                FindingLink.target_id.in_(wanted),
                Finding.deleted_at.is_(None),
                Finding.id.not_in(ids[RecordType.FINDING]),
            )
        ):
            found.append(
                (finding.code, "finding", finding.created_by, codes[link.target_id], EFFECT)
            )
    people = people_of(session, {f[2] for f in found})
    return [
        Dependent(
            claim=claim,
            kind=kind,
            author=people[author][0],
            author_kind=people[author][1],
            cites=cites,
            effect=effect,
        )
        for claim, kind, author, cites, effect in dict.fromkeys(found)
    ]


def start(
    session: Session, incident: Incident, batch: ImportBatch, principal: Principal, at: datetime
) -> None:
    rows = records_of(session, [batch.id])
    tombstone(session, batch, rows, at)
    batch.rolled_back_at = at
    batch.rolled_back_by = principal.id
