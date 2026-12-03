import enum
import uuid
from datetime import datetime

import sqlalchemy as sa
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record, utcnow
from imladris.server.db import Base, text_enum, uuid_pk


class EvidenceType(enum.StrEnum):
    FILE = "file"
    LOG_EXTRACT = "log_extract"
    COMMAND_OUTPUT = "command_output"
    SCREENSHOT = "screenshot"
    WRITTEN_OBSERVATION = "written_observation"


class Storage(enum.StrEnum):
    STORED = "stored"
    EXTERNAL = "external"


class CustodyAction(enum.StrEnum):
    COLLECTED = "collected"
    ACCESSED = "accessed"
    TRANSFERRED = "transferred"
    EXPORTED = "exported"
    VERIFIED = "verified"
    REDACTION_CREATED = "redaction_created"


class Evidence(Base, Record):
    """Immutable once saved: the database refuses UPDATE and DELETE (ADR 0002)."""

    __tablename__ = "evidence"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    code: Mapped[str]
    title: Mapped[str]
    type: Mapped[EvidenceType] = mapped_column(text_enum(EvidenceType))
    description: Mapped[str] = mapped_column(default="")
    filename: Mapped[str | None]
    sha256: Mapped[str]
    size_bytes: Mapped[int] = mapped_column(sa.BigInteger)
    storage: Mapped[Storage] = mapped_column(text_enum(Storage))
    external_location: Mapped[str | None]
    source_system: Mapped[str] = mapped_column(default="")
    collection_method: Mapped[str] = mapped_column(default="")
    collected_at: Mapped[datetime]
    collected_by: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("principal.id"))
    supersedes_id: Mapped[uuid.UUID | None] = mapped_column(sa.ForeignKey("evidence.id"))
    redacted_from_id: Mapped[uuid.UUID | None] = mapped_column(sa.ForeignKey("evidence.id"))


class EvidenceNamedMember(Base, Record):
    """A named member who may see a restricted item's content. No active rows: unrestricted."""

    __tablename__ = "evidence_named_member"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    evidence_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("evidence.id"))
    principal_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("principal.id"))


class CustodyEntry(Base):
    """One line of an item's Chain of Custody. Append-only in the database."""

    __tablename__ = "custody_entry"

    id: Mapped[int] = mapped_column(sa.BigInteger, sa.Identity(), primary_key=True)
    evidence_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("evidence.id"))
    occurred_at: Mapped[datetime] = mapped_column(default=utcnow)
    by_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("principal.id"))
    action: Mapped[CustodyAction] = mapped_column(text_enum(CustodyAction))
    detail: Mapped[str] = mapped_column(default="")
    hash_verified: Mapped[bool] = mapped_column(default=False)
