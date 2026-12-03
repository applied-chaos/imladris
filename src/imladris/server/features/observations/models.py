import enum
import uuid
from datetime import datetime
from typing import Any

import sqlalchemy as sa
from sqlalchemy.dialects.postgresql import JSONB
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, uuid_pk


class Kind(enum.StrEnum):
    HOST = "host"
    IP_ADDRESS = "ip_address"
    DOMAIN_NAME = "domain_name"
    NETWORK = "network"
    SERVICE = "service"
    FILE = "file"
    USER_ACCOUNT = "user_account"
    IDENTITY = "identity"
    THREAT_ACTOR = "threat_actor"
    EXPOSURE = "exposure"


CODE_PREFIX: dict[Kind, str] = {
    Kind.HOST: "HO",
    Kind.IP_ADDRESS: "IP",
    Kind.DOMAIN_NAME: "DN",
    Kind.NETWORK: "NW",
    Kind.SERVICE: "SV",
    Kind.FILE: "FI",
    Kind.USER_ACCOUNT: "UA",
    Kind.IDENTITY: "ID",
    Kind.THREAT_ACTOR: "TA",
    Kind.EXPOSURE: "EX",
}


class Observation(Base, Record):
    """Something seen in one Incident (ADR 0001). Kind-specific fields live in `attributes`."""

    __tablename__ = "observation"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    kind: Mapped[str]
    code: Mapped[str]
    natural_key: Mapped[str]
    name: Mapped[str]
    attributes: Mapped[dict[str, Any]] = mapped_column(JSONB)
    merged_into_id: Mapped[uuid.UUID | None] = mapped_column(
        sa.ForeignKey("observation.id"), default=None
    )


class Relationship(Base, Record):
    __tablename__ = "relationship"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    code: Mapped[str]
    type: Mapped[str]
    source_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("observation.id"))
    target_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("observation.id"))
    start_time: Mapped[datetime | None]
    stop_time: Mapped[datetime | None]
    confidence: Mapped[int | None]
    description: Mapped[str] = mapped_column(default="")


class ObservationMerge(Base, Record):
    """One Merge: `absorbed` became a tombstone pointing at `survivor`. Reversed, never deleted."""

    __tablename__ = "observation_merge"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    survivor_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("observation.id"))
    absorbed_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("observation.id"))
    duplicate_of_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("relationship.id"))
    changed: Mapped[dict[str, Any]] = mapped_column(JSONB)
    moved: Mapped[dict[str, Any]] = mapped_column(JSONB)
    reversed_at: Mapped[datetime | None] = mapped_column(default=None)
    reversed_by: Mapped[uuid.UUID | None] = mapped_column(
        sa.ForeignKey("principal.id"), default=None
    )
