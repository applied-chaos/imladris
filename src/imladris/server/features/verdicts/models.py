import enum
import uuid
from datetime import datetime

import sqlalchemy as sa
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, text_enum, uuid_pk
from imladris.server.review import ReviewState


class VerdictValue(enum.StrEnum):
    MALICIOUS = "malicious"
    SUSPICIOUS = "suspicious"
    BENIGN = "benign"
    UNKNOWN = "unknown"


class Verdict(Base, Record):
    """A claim that one Observation is malicious, suspicious, benign or unknown (ADR 0006).

    There is no Indicator entity: this is the claim, and Citations are its Evidence."""

    __tablename__ = "verdict"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    code: Mapped[str]
    observation_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("observation.id"))
    verdict: Mapped[VerdictValue] = mapped_column(text_enum(VerdictValue))
    confidence: Mapped[int | None]
    review_state: Mapped[ReviewState] = mapped_column(text_enum(ReviewState))
    reviewed_at: Mapped[datetime | None] = mapped_column(default=None)
