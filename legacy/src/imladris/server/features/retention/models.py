import uuid
from datetime import datetime
from typing import Any

import sqlalchemy as sa
from sqlalchemy.dialects.postgresql import JSONB
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Audited, Record
from imladris.server.db import Base, uuid_pk


class SystemSetting(Base, Audited):
    """Key/value system settings; changes land in the audit log with no Incident."""

    __tablename__ = "system_setting"

    id: Mapped[uuid.UUID] = uuid_pk()
    key: Mapped[str] = mapped_column(unique=True)
    value: Mapped[Any] = mapped_column(JSONB)


class RetentionPeriod(Base, Record):
    """How long a closed Incident is kept; created_by is the Lead who set it. Cleared on reopen."""

    __tablename__ = "retention_period"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    years: Mapped[int] = mapped_column(sa.SmallInteger)
    closed_at: Mapped[datetime]
    expires_at: Mapped[datetime]


class IncidentTombstone(Base, Audited):
    """What a Purge leaves behind; only `blobs_removed_at` may change, and nothing is deleted."""

    __tablename__ = "incident_tombstone"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(unique=True)
    code: Mapped[str] = mapped_column(unique=True)
    title: Mapped[str]
    opened_at: Mapped[datetime]
    closed_at: Mapped[datetime]
    retention_years: Mapped[int] = mapped_column(sa.SmallInteger)
    retention_set_by: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("principal.id"))
    expires_at: Mapped[datetime]
    purged_at: Mapped[datetime]
    purged_by: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("principal.id"))
    manifest: Mapped[list[dict[str, Any]]] = mapped_column(JSONB)
    manifest_sha256: Mapped[str]
    blobs_removed_at: Mapped[datetime | None] = mapped_column(default=None)
