from datetime import datetime
from enum import StrEnum
from typing import Annotated

from pydantic import BaseModel, Field, StringConstraints

from imladris.server.features.incidents.models import IncidentStatus
from imladris.server.features.retention.schemas import RetentionOut, Years

Note = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=1500)]


class PhaseState(StrEnum):
    DONE = "done"
    CURRENT = "current"
    NEXT = "next"


class ChangeKind(StrEnum):
    ADVANCE = "advance"
    REOPEN = "reopen"


class StatusChangeIn(BaseModel):
    to: IncidentStatus = Field(description="The phase after the current one")
    note: Note = Field(description="Recorded on the Timeline and in the audit")
    retention_years: Years | None = Field(
        default=None,
        description="Retention Period when closing; the system default when omitted",
    )


class ReopenIn(BaseModel):
    note: Note = Field(description="Why the Incident is reopened")


class PhaseOut(BaseModel):
    status: IncidentStatus
    state: PhaseState
    reached_at: datetime | None = Field(description="Null until the phase is reached")


class StatusChangeOut(BaseModel):
    event: str = Field(description="Code of the Event on the Timeline")
    at: datetime
    from_status: IncidentStatus | None = Field(description="Null for the Incident opening")
    to_status: IncidentStatus
    kind: ChangeKind
    note: str
    by: str


class IncidentStatusOut(BaseModel):
    status: IncidentStatus
    since: datetime
    next: IncidentStatus | None = Field(description="Null once closed")
    read_only: bool
    close_blocked: str | None = Field(description="Why Close Incident is unavailable, if it is")
    phases: list[PhaseOut]
    changes: list[StatusChangeOut] = Field(description="Newest first")
    retention: RetentionOut | None = Field(
        description="The Retention Period while the Incident is closed"
    )
    default_retention_years: Years = Field(description="Offered when closing")
