import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, uuid_pk


class AgentTokenIncident(Base, Record):
    """An Incident an Agent token may act in."""

    __tablename__ = "agent_token_incident"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    token_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("agent_token.id"))
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
