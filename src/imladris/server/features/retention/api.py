import uuid

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Request, status
from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.auth import DbSession, usernames
from imladris.server.blobs import BlobStore
from imladris.server.features.incidents.models import Incident, IncidentStatus
from imladris.server.features.retention import purge as purging
from imladris.server.features.retention import service
from imladris.server.features.retention.access import AsAdmin
from imladris.server.features.retention.models import IncidentTombstone, RetentionPeriod
from imladris.server.features.retention.schemas import (
    ClosedIncidentOut,
    CountOut,
    DefaultIn,
    IncidentCode,
    ManifestEntryOut,
    PurgeIn,
    PurgePreviewOut,
    PurgeState,
    RetentionOverviewOut,
    TombstoneOut,
)

router = APIRouter(prefix="/admin/retention", tags=["retention"])


def _tombstone_out(t: IncidentTombstone, names: dict[uuid.UUID, str]) -> TombstoneOut:
    return TombstoneOut(
        code=t.code,
        title=t.title,
        opened_at=t.opened_at,
        closed_at=t.closed_at,
        purged_at=t.purged_at,
        purged_by=names[t.purged_by],
        retention_years=t.retention_years,
        retention_set_by=names[t.retention_set_by],
        expires_at=t.expires_at,
        manifest=[ManifestEntryOut(**m) for m in t.manifest],
        manifest_sha256=t.manifest_sha256,
        bytes_removed=t.blobs_removed_at is not None,
    )


def _overview(session: Session) -> RetentionOverviewOut:
    live = session.execute(
        sa.select(Incident, RetentionPeriod)
        .join(RetentionPeriod, RetentionPeriod.incident_id == Incident.id)
        .where(
            Incident.status == IncidentStatus.CLOSED,
            Incident.deleted_at.is_(None),
            RetentionPeriod.deleted_at.is_(None),
        )
    ).all()
    stamp = utcnow()
    tombstones = list(
        session.scalars(sa.select(IncidentTombstone).order_by(IncidentTombstone.purged_at.desc()))
    )
    names = usernames(
        session,
        {r.created_by for _, r in live}
        | {t.retention_set_by for t in tombstones}
        | {t.purged_by for t in tombstones},
    )
    closed = [
        ClosedIncidentOut(
            code=i.code,
            title=i.title,
            status=i.status,
            closed_at=r.closed_at,
            set_by=names[r.created_by],
            years=r.years,
            expires_at=r.expires_at,
            purge=PurgeState.ELIGIBLE if r.expires_at <= stamp else PurgeState.NOT_YET,
        )
        for i, r in live
    ]
    closed += [
        ClosedIncidentOut(
            code=t.code,
            title=t.title,
            status=IncidentStatus.CLOSED,
            closed_at=t.closed_at,
            set_by=names[t.retention_set_by],
            years=t.retention_years,
            expires_at=t.expires_at,
            purge=PurgeState.PURGED,
        )
        for t in tombstones
    ]
    closed.sort(key=lambda c: c.code, reverse=True)
    return RetentionOverviewOut(
        default_years=service.default_years(session),
        allowed_years=list(service.ALLOWED_YEARS),
        closed=closed,
        tombstones=[_tombstone_out(t, names) for t in tombstones],
    )


def _closed_incident(session: Session, code: str) -> Incident:
    incident = session.scalar(
        sa.select(Incident).where(Incident.code == code, Incident.deleted_at.is_(None))
    )
    if incident is None or incident.status is not IncidentStatus.CLOSED:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "No closed Incident has that code")
    return incident


@router.get("")
def overview(_admin: AsAdmin, session: DbSession) -> RetentionOverviewOut:
    """Closed Incidents with their Retention Periods, and the tombstones of purged ones.

    Metadata only: an Admin never sees an Incident's contents.
    """
    return _overview(session)


@router.put("/default")
def set_default(body: DefaultIn, _admin: AsAdmin, session: DbSession) -> RetentionOverviewOut:
    """Set the default Retention Period for Incidents closed from now on."""
    service.set_default_years(session, body.years)
    session.commit()
    return _overview(session)


@router.get("/incidents/{incident_code}/purge")
def preview(incident_code: IncidentCode, _admin: AsAdmin, session: DbSession) -> PurgePreviewOut:
    """What a Purge of this closed Incident would remove and keep."""
    incident = _closed_incident(session, incident_code)
    period = service.live_retention(session, incident)
    if period is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "No closed Incident has that code")
    manifest = purging.manifest_for(session, incident)
    stored = [m for m in manifest if m["stored"]]
    return PurgePreviewOut(
        code=incident.code,
        title=incident.title,
        closed_at=period.closed_at,
        expires_at=period.expires_at,
        eligible=period.expires_at <= utcnow(),
        evidence_items=len(stored),
        evidence_bytes=sum(m["size_bytes"] for m in stored),
        case_data=[
            CountOut(label=k, count=n) for k, n in purging.case_data_counts(session, incident)
        ],
        manifest_hashes=len(manifest),
        manifest_sha256=purging.manifest_digest(manifest),
    )


@router.post("/incidents/{incident_code}/purge")
def purge(
    incident_code: IncidentCode,
    body: PurgeIn,
    request: Request,
    admin: AsAdmin,
    session: DbSession,
) -> TombstoneOut:
    """Approve the Purge of an expired closed Incident.

    Removes its Evidence bytes and case data and leaves a tombstone. Repeating the request for an
    Incident already purged finishes any byte removal still pending and returns the tombstone.
    """
    blobs: BlobStore = request.app.state.blobs
    tombstone = session.scalar(
        sa.select(IncidentTombstone).where(IncidentTombstone.code == incident_code)
    )
    if tombstone is None:
        incident = _closed_incident(session, incident_code)
        tombstone = purging.purge(session, blobs, incident, body.confirm, admin)
    else:
        purging.sweep_blobs(session, blobs, tombstone)
    return _tombstone_out(
        tombstone, usernames(session, {tombstone.purged_by, tombstone.retention_set_by})
    )
