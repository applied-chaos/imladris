import enum
import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, text_enum, uuid_pk


class Stance(enum.StrEnum):
    SUPPORTS = "supports"
    REFUTES = "refutes"


class ClaimType(enum.StrEnum):
    """Kinds of record that can cite Evidence; the registry in `claims.py` covers every member."""

    RELATIONSHIP = "relationship"
    EVENT = "event"
    CLOCK_SKEW = "clock_skew"
    FINDING = "finding"
    OBSERVATION = "observation"
    VERDICT = "verdict"
    REFERENCE_LINK = "reference_link"


class Citation(Base, Record):
    """A pointer from a claim to Evidence. The claim is polymorphic, so it has no foreign key."""

    __tablename__ = "citation"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    claim_type: Mapped[ClaimType] = mapped_column(text_enum(ClaimType))
    claim_id: Mapped[uuid.UUID]
    evidence_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("evidence.id"))
    locator: Mapped[str] = mapped_column(default="")
    excerpt: Mapped[str] = mapped_column(default="")
    stance: Mapped[Stance] = mapped_column(text_enum(Stance))
