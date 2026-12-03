"""Purge: the only hard delete. Removes an expired closed Incident, leaves a tombstone."""

import hashlib
import uuid
from dataclasses import dataclass
from graphlib import TopologicalSorter
from typing import Any

import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.auth import Principal
from imladris.server.blobs import BlobStore, lock_blob
from imladris.server.features.evidence.models import Evidence, Storage
from imladris.server.features.incidents.access import lock_incident
from imladris.server.features.incidents.models import Incident, IncidentStatus
from imladris.server.features.retention.models import IncidentTombstone, RetentionPeriod
from imladris.server.features.retention.service import live_retention

PURGING_SETTING = "imladris.purging"
NOT_EXPIRED = "The Retention Period has not expired"
NOT_CLOSED = "Only a closed Incident can be purged"

# Tables that mention incident_id but outlive a Purge.
_KEEP = frozenset({"incident_tombstone"})

CASE_DATA_LABELS = {
    "observation": "Observations",
    "relationship": "Relationships",
    "event": "Events",
    "finding": "Findings",
    "verdict": "Verdicts",
    "reference_link": "Reference Data links",
    "import_batch": "Imports",
}


@dataclass(frozen=True)
class Owned:
    table: str
    where: sa.ColumnElement[bool]


def owned_tables(session: Session) -> list[Owned]:
    """Tables holding the Incident's rows (`incident_id` or an FK to one), children first."""
    conn = session.connection()
    incident: sa.BindParameter[uuid.UUID] = sa.bindparam("incident")
    owned: dict[str, sa.ColumnElement[bool]] = {"incident": sa.column("id") == incident}
    direct = conn.execute(
        sa.text(
            "SELECT table_name FROM information_schema.columns "
            "WHERE table_schema = 'public' AND column_name = 'incident_id'"
        )
    ).scalars()
    owned.update({t: sa.column("incident_id") == incident for t in direct if t not in _KEEP})
    fks = conn.execute(
        sa.text("""
            SELECT c.conrelid::regclass::text, a.attname, c.confrelid::regclass::text, pa.attname
            FROM pg_constraint c
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
            JOIN pg_attribute pa ON pa.attrelid = c.confrelid AND pa.attnum = c.confkey[1]
            WHERE c.contype = 'f' AND array_length(c.conkey, 1) = 1
              AND c.connamespace = 'public'::regnamespace
        """)
    ).all()
    grew = True
    while grew:
        grew = False
        for child, column, parent, parent_column in fks:
            if parent in owned and child not in owned and child not in _KEEP:
                owned[child] = sa.column(column).in_(
                    sa.select(sa.column(parent_column))
                    .select_from(sa.table(parent))
                    .where(owned[parent])
                )
                grew = True
    deleted_first: TopologicalSorter[str] = TopologicalSorter()
    for table in owned:
        deleted_first.add(table)
    for child, _, parent, _ in fks:
        if child in owned and parent in owned and child != parent:
            deleted_first.add(parent, child)
    return [Owned(t, owned[t]) for t in deleted_first.static_order()]


def case_data_counts(session: Session, incident: Incident) -> list[tuple[str, int]]:
    soft_deletable = set(
        session.execute(
            sa.text(
                "SELECT table_name FROM information_schema.columns WHERE table_schema = 'public' "
                "AND column_name IN ('incident_id', 'deleted_at') "
                "GROUP BY table_name HAVING count(*) = 2"
            )
        ).scalars()
    )
    return [
        (
            label,
            session.execute(
                sa.select(sa.func.count())
                .select_from(sa.table(table))
                .where(sa.column("incident_id") == incident.id, sa.column("deleted_at").is_(None))
            ).scalar_one(),
        )
        for table, label in CASE_DATA_LABELS.items()
        if table in soft_deletable
    ]


def manifest_for(session: Session, incident: Incident) -> list[dict[str, Any]]:
    rows = session.execute(
        sa.select(Evidence.code, Evidence.sha256, Evidence.size_bytes, Evidence.storage)
        .where(Evidence.incident_id == incident.id)
        .order_by(Evidence.code)
    )
    return [
        {"code": code, "sha256": sha, "size_bytes": size, "stored": storage is Storage.STORED}
        for code, sha, size, storage in rows
    ]


def manifest_digest(manifest: list[dict[str, Any]]) -> str:
    lines = "".join(f"{m['code']} {m['sha256']} {m['size_bytes']}\n" for m in manifest)
    return hashlib.sha256(lines.encode()).hexdigest()


def eligibility(session: Session, incident: Incident) -> RetentionPeriod:
    """The Incident's Retention Period if it is closed and expired; otherwise 409."""
    period = live_retention(session, incident)
    if incident.status is not IncidentStatus.CLOSED or period is None:
        raise HTTPException(status.HTTP_409_CONFLICT, NOT_CLOSED)
    if period.expires_at > utcnow():
        raise HTTPException(status.HTTP_409_CONFLICT, NOT_EXPIRED)
    return period


def sweep_blobs(session: Session, blobs: BlobStore, tombstone: IncidentTombstone) -> None:
    """Delete the Incident's bytes unless other Evidence holds the same content; safe to repeat."""
    if tombstone.blobs_removed_at is not None:
        return
    for sha256 in sorted({m["sha256"] for m in tombstone.manifest if m["stored"]}):
        lock_blob(session, sha256)
        if not session.scalar(sa.select(sa.exists().where(Evidence.sha256 == sha256))):
            blobs.delete(sha256)
        session.commit()
    tombstone.blobs_removed_at = utcnow()
    session.commit()


def purge(
    session: Session, blobs: BlobStore, incident: Incident, confirm: str, admin: Principal
) -> IncidentTombstone:
    lock_incident(session, incident)
    if confirm != incident.code:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"Type {incident.code} to confirm"
        )
    period = eligibility(session, incident)
    manifest = manifest_for(session, incident)
    incident_id: uuid.UUID = incident.id
    tombstone = IncidentTombstone(
        incident_id=incident_id,
        code=incident.code,
        title=incident.title,
        opened_at=incident.created_at,
        closed_at=period.closed_at,
        retention_years=period.years,
        retention_set_by=period.created_by,
        expires_at=period.expires_at,
        purged_at=utcnow(),
        purged_by=admin.id,
        manifest=manifest,
        manifest_sha256=manifest_digest(manifest),
    )
    tables = owned_tables(session)
    session.expunge_all()
    session.add(tombstone)
    session.flush()
    session.execute(
        sa.text("SELECT set_config(:name, :value, true)"),
        {"name": PURGING_SETTING, "value": str(incident_id)},
    )
    for owned in tables:
        session.execute(
            sa.delete(sa.table(owned.table)).where(owned.where), {"incident": incident_id}
        )
    session.execute(sa.text("DELETE FROM code_counter WHERE scope = :i"), {"i": incident_id})
    session.commit()
    sweep_blobs(session, blobs, tombstone)
    return tombstone
