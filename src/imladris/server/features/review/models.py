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
    """Kinds of claim that have a Review State; later features add members and widen the CHECK."""

    FINDING = "finding"
    RELATIONSHIP = "relationship"
    EVENT = "event"
    VERDICT = "verdict"
    REFERENCE_LINK = "reference_link"


class ClaimReview(Base, Record):
    """The Review State of one claim. No row means accepted: a human made it and nobody has acted.

    Agent claims get a `proposed` row when they are created; a review updates the row in place
    (the audit log keeps every step) or, for a human's claim, creates it.
    """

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
