import enum
import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, text_enum, uuid_pk
from imladris.server.features.citations.models import Stance


class LinkTarget(enum.StrEnum):
    """What a Finding can cite besides Evidence (Evidence uses the shared Citation table)."""

    RELATIONSHIP = "relationship"
    FINDING = "finding"
    EVENT = "event"


def statement_key(statement: str) -> str:
    """Findings with the same statement ignoring case and spacing are the same Finding."""
    return " ".join(statement.lower().split())


class Finding(Base, Record):
    __tablename__ = "finding"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    code: Mapped[str]
    statement: Mapped[str]
    narrative: Mapped[str] = mapped_column(default="")
    confidence: Mapped[int | None]

    def statement_key(self) -> str:
        return statement_key(self.statement)


class FindingLink(Base, Record):
    """Cites a record that is not Evidence, so `target_id` has no foreign key."""

    __tablename__ = "finding_link"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    finding_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("finding.id"))
    target_type: Mapped[LinkTarget] = mapped_column(text_enum(LinkTarget))
    target_id: Mapped[uuid.UUID]
    stance: Mapped[Stance] = mapped_column(text_enum(Stance))
    locator: Mapped[str] = mapped_column(default="")
    excerpt: Mapped[str] = mapped_column(default="")
