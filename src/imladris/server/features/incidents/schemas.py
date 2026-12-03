from datetime import datetime
from typing import Annotated

from pydantic import BaseModel, Field, StringConstraints

from imladris.server.features.incidents.models import IncidentStatus, Role

Title = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]
Username = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]


class MemberIn(BaseModel):
    username: Username
    role: Role


class IncidentCreate(BaseModel):
    title: Title
    summary: str = Field(default="", max_length=10_000)
    members: list[MemberIn] = Field(
        default_factory=list, description="Initial members besides the creator, who is Lead"
    )


class IncidentOut(BaseModel):
    code: str
    title: str
    summary: str
    status: IncidentStatus
    your_role: Role
    created_at: datetime
    last_activity_at: datetime
    counts: dict[str, int] = Field(description="Per-Incident counts, e.g. members, findings")


class MemberOut(BaseModel):
    username: str
    display_name: str
    role: Role
    added_by: str
    added_at: datetime
    restricted_evidence: list[str] = []


class RoleChange(BaseModel):
    role: Role


class AuditEntryOut(BaseModel):
    occurred_at: datetime
    author: str
    entity_type: str
    action: str
    before: dict[str, object] | None
    after: dict[str, object] | None
