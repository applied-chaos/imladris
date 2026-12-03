import uuid

import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Kind, Observation


def live_observations(incident: Incident) -> list[sa.ColumnElement[bool]]:
    """Filters for Observations that are neither deleted nor Merge tombstones."""
    return [
        Observation.incident_id == incident.id,
        Observation.deleted_at.is_(None),
        Observation.merged_into_id.is_(None),
    ]


def find_observation(
    session: Session, incident: Incident, code: str, *, tombstones: bool = False
) -> Observation:
    filters = (
        [Observation.incident_id == incident.id, Observation.deleted_at.is_(None)]
        if tombstones
        else live_observations(incident)
    )
    found = session.scalar(sa.select(Observation).where(*filters, Observation.code == code))
    if found is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Observation not found")
    return found


def key_holder(
    session: Session,
    incident: Incident,
    kind: Kind,
    key: str,
    *,
    other_than: uuid.UUID | None = None,
) -> Observation | None:
    """The live Observation that already has this natural key, if any."""
    return session.scalar(
        sa.select(Observation).where(
            *live_observations(incident),
            Observation.kind == kind,
            Observation.natural_key == key,
            Observation.id != (other_than or uuid.UUID(int=0)),
        )
    )


def ensure_key_free(
    session: Session,
    incident: Incident,
    kind: Kind,
    key: str,
    *,
    other_than: uuid.UUID | None = None,
) -> None:
    """Refuse a key held by a live Observation or a Merge tombstone, so Unmerge stays possible.
    Tombstones merged into `other_than` do not count: it may take over their values."""
    clash = key_holder(session, incident, kind, key, other_than=other_than)
    if clash:
        raise HTTPException(
            status.HTTP_409_CONFLICT, f"Already recorded in this Incident as {clash.code}"
        )
    tombstone = session.execute(
        sa.select(Observation.code, Observation.merged_into_id).where(
            Observation.incident_id == incident.id,
            Observation.deleted_at.is_(None),
            Observation.merged_into_id.is_not(None),
            Observation.merged_into_id != (other_than or uuid.UUID(int=0)),
            Observation.id != (other_than or uuid.UUID(int=0)),
            Observation.kind == kind,
            Observation.natural_key == key,
        )
    ).first()
    if tombstone:
        survivor = session.get_one(Observation, tombstone.merged_into_id)
        raise HTTPException(
            status.HTTP_409_CONFLICT,
            f"Already recorded in this Incident as {tombstone.code}, merged into {survivor.code}",
        )
