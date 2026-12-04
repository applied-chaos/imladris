import enum
import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, text_enum, uuid_pk


class IncidentStatus(enum.StrEnum):
    OPEN = "open"
    CONTAINED = "contained"
    ERADICATED = "eradicated"
    RECOVERED = "recovered"
    CLOSED = "closed"


class Role(enum.StrEnum):
    VIEWER = "viewer"
    ANALYST = "analyst"
    LEAD = "lead"

    @property
    def rank(self) -> int:
        return _RANK[self]

    def at_least(self, other: "Role") -> bool:
        return self.rank >= other.rank


_RANK = {Role.VIEWER: 0, Role.ANALYST: 1, Role.LEAD: 2}


class Incident(Base, Record):
    __tablename__ = "incident"
    __audit_incident_attr__ = "id"

    id: Mapped[uuid.UUID] = uuid_pk()
    code: Mapped[str] = mapped_column(unique=True)
    title: Mapped[str]
    summary: Mapped[str] = mapped_column(default="")
    status: Mapped[IncidentStatus] = mapped_column(
        text_enum(IncidentStatus), default=IncidentStatus.OPEN
    )


class Membership(Base, Record):
    __tablename__ = "membership"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    principal_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("principal.id"))
    role: Mapped[Role] = mapped_column(text_enum(Role))
