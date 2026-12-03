import enum
import uuid
from datetime import datetime
from typing import Any

import sqlalchemy as sa
from sqlalchemy.dialects.postgresql import JSONB
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record, utcnow
from imladris.server.db import Base, text_enum, uuid_pk


class EventKind(enum.StrEnum):
    AUTHENTICATION = "authentication"
    EXECUTION = "execution"
    NETWORK = "network"
    FILE = "file"
    OTHER = "other"


class Precision(enum.StrEnum):
    SECOND = "second"
    MINUTE = "minute"
    HOUR = "hour"
    DAY = "day"


class ReviewState(enum.StrEnum):
    PROPOSED = "proposed"
    ACCEPTED = "accepted"
    REJECTED = "rejected"


class RefType(enum.StrEnum):
    THREAT_ACTOR = "threat_actor"
    ATTACK_PATTERN = "attack_pattern"


class ExportFormat(enum.StrEnum):
    PDF = "pdf"
    CSV = "csv"
    JSON = "json"
    STIX = "stix"


class Event(Base, Record):
    """Something that happened. `starts_at` is the time as the source clock recorded it, in UTC."""

    __tablename__ = "event"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    code: Mapped[str]
    kind: Mapped[EventKind] = mapped_column(text_enum(EventKind))
    description: Mapped[str]
    starts_at: Mapped[datetime]
    ends_at: Mapped[datetime | None]
    precision: Mapped[Precision] = mapped_column(text_enum(Precision))
    original_timestamp: Mapped[str] = mapped_column(default="")
    source_zone: Mapped[str] = mapped_column(default="UTC")
    recorded_at: Mapped[datetime] = mapped_column(default=utcnow)
    review_state: Mapped[ReviewState] = mapped_column(text_enum(ReviewState))
    import_code: Mapped[str | None]


class EventLink(Base, Record):
    """An Event's link to an Observation, or to a Threat Actor or Attack Pattern by code.

    Reference Data (#10) is not a table yet, so those two are held as codes without a foreign key.
    """

    __tablename__ = "event_link"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    event_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("event.id"))
    observation_id: Mapped[uuid.UUID | None] = mapped_column(sa.ForeignKey("observation.id"))
    ref_type: Mapped[RefType | None] = mapped_column(text_enum(RefType))
    ref_code: Mapped[str | None]


class ClockSkew(Base, Record):
    """Seconds to add to times a Host recorded. One live row per Host; a new one replaces it."""

    __tablename__ = "clock_skew"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    host_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("observation.id"))
    offset_seconds: Mapped[int]
    note: Mapped[str] = mapped_column(default="")


class SavedFilter(Base, Record):
    __tablename__ = "saved_filter"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    name: Mapped[str]
    filters: Mapped[dict[str, Any]] = mapped_column(JSONB)
    columns: Mapped[list[str]] = mapped_column(JSONB)


class TimelineExport(Base, Record):
    """One export, kept so the audit history shows who exported what, with the file's hash."""

    __tablename__ = "timeline_export"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    format: Mapped[ExportFormat] = mapped_column(text_enum(ExportFormat))
    sha256: Mapped[str]
    size_bytes: Mapped[int] = mapped_column(sa.BigInteger)
    event_count: Mapped[int]
    filters: Mapped[dict[str, Any]] = mapped_column(JSONB)
    columns: Mapped[list[str]] = mapped_column(JSONB)
    options: Mapped[dict[str, Any]] = mapped_column(JSONB)
