import uuid
from typing import Any

import sqlalchemy as sa
from fastapi import HTTPException
from sqlalchemy.orm import Session

from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Kind, Observation


def live(incident: Incident) -> list[Any]:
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
        else live(incident)
    )
    found = session.scalar(sa.select(Observation).where(*filters, Observation.code == code))
    if found is None:
        raise HTTPException(404, "Observation not found")
    return found


def ensure_key_free(
    session: Session,
    incident: Incident,
    kind: Kind,
    key: str,
    *,
    other_than: uuid.UUID | None = None,
) -> None:
    clash = session.scalar(
        sa.select(Observation.code).where(
            *live(incident),
            Observation.kind == kind,
            Observation.natural_key == key,
            Observation.id != (other_than or uuid.UUID(int=0)),
        )
    )
    if clash:
        raise HTTPException(409, f"Already recorded in this Incident as {clash}")
