import enum
import uuid
from datetime import datetime

import sqlalchemy as sa
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, text_enum, uuid_pk


class ReviewState(enum.StrEnum):
    ACCEPTED = "accepted"
    PROPOSED = "proposed"
    REJECTED = "rejected"


class ReviewKind(enum.StrEnum):
    """Claim kinds with a Review State; each is also a `ClaimType` (a test pins this)."""

    FINDING = "finding"
    RELATIONSHIP = "relationship"
    EVENT = "event"
    VERDICT = "verdict"
    REFERENCE_LINK = "reference_link"
    OBSERVATION = "observation"
    CLOCK_SKEW = "clock_skew"


class ClaimReview(Base, Record):
    """The Review State of one claim; no row means accepted.
    Agent claims get a `proposed` row on creation; a review updates it in place."""

    __tablename__ = "claim_review"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    claim_kind: Mapped[ReviewKind] = mapped_column(text_enum(ReviewKind))
    claim_id: Mapped[uuid.UUID]
    state: Mapped[ReviewState] = mapped_column(text_enum(ReviewState))
    reviewed_by: Mapped[uuid.UUID | None] = mapped_column(
        sa.ForeignKey("principal.id"), default=None
    )
    reviewed_at: Mapped[datetime | None] = mapped_column(default=None)
    reason: Mapped[str] = mapped_column(default="")
