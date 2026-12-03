import enum
import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, text_enum, uuid_pk


class ReportFormat(enum.StrEnum):
    MARKDOWN = "markdown"
    PDF = "pdf"
    JSON = "json"


class ReportApproval(Base, Record):
    """A Lead approving the Report as it stood; `content_sha256` is the hash of its content."""

    __tablename__ = "report_approval"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    version: Mapped[int]
    content_sha256: Mapped[str]


class ReportExport(Base, Record):
    """One export, so the audit history shows who exported what, with the file's hash."""

    __tablename__ = "report_export"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    format: Mapped[ReportFormat] = mapped_column(text_enum(ReportFormat))
    sha256: Mapped[str]
    size_bytes: Mapped[int] = mapped_column(sa.BigInteger)
    version_label: Mapped[str]
