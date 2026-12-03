import enum
import uuid
from datetime import datetime

import sqlalchemy as sa
from sqlalchemy.dialects.postgresql import JSONB
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, text_enum, uuid_pk

DUPLICATE_PREFIX = "duplicates "


class RecordType(enum.StrEnum):
    OBSERVATION = "observation"
    RELATIONSHIP = "relationship"
    EVENT = "event"
    FINDING = "finding"
    VERDICT = "verdict"
    CLOCK_SKEW = "clock_skew"
    REFERENCE_LINK = "reference_link"


class Outcome(enum.StrEnum):
    CREATED = "created"
    MATCHED = "matched"


class ImportBatch(Base, Record):
    """One Import: the records one Author loaded from one source, reversible as a unit."""

    __tablename__ = "import_batch"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    code: Mapped[str]
    source: Mapped[str]
    bundle_version: Mapped[str]
    bundle_sha256: Mapped[str]
    rolled_back_at: Mapped[datetime | None] = mapped_column(default=None)
    rolled_back_by: Mapped[uuid.UUID | None] = mapped_column(
        sa.ForeignKey("principal.id"), default=None
    )


class ImportRecord(Base, Record):
    """A record an Import created, or found already recorded by natural key and left alone.

    `record_id` is polymorphic (no foreign key). Only `created` records are rolled back.
    `added` holds the ids of Citations and links a `matched` record gained from this Import."""

    __tablename__ = "import_record"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    import_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("import_batch.id"))
    record_type: Mapped[RecordType] = mapped_column(text_enum(RecordType))
    record_id: Mapped[uuid.UUID]
    code: Mapped[str]
    local_id: Mapped[str]
    outcome: Mapped[Outcome] = mapped_column(text_enum(Outcome))
    warnings: Mapped[list[str]] = mapped_column(JSONB, default=list)
    added: Mapped[list[str]] = mapped_column(JSONB, default=list)
