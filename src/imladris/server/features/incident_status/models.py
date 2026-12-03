import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, text_enum, uuid_pk
from imladris.server.features.incidents.models import IncidentStatus


class IncidentStatusChange(Base, Record):
    """One move between phases and the Event it put on the Timeline; opening has no from_status."""

    __tablename__ = "incident_status_change"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    event_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("event.id"))
    from_status: Mapped[IncidentStatus | None] = mapped_column(text_enum(IncidentStatus))
    to_status: Mapped[IncidentStatus] = mapped_column(text_enum(IncidentStatus))
    note: Mapped[str]
