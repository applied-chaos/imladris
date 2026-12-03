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


CODE_PREFIX: dict[Kind, str] = {
    Kind.HOST: "HO",
    Kind.IP_ADDRESS: "IP",
    Kind.DOMAIN_NAME: "DN",
    Kind.NETWORK: "NW",
    Kind.SERVICE: "SV",
    Kind.FILE: "FI",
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
