from datetime import datetime
from typing import Literal

from pydantic import BaseModel, Field

from imladris.server.features.incidents.models import IncidentStatus
from imladris.server.features.report.models import ReportFormat

ExcludedReason = Literal["unsupported", "refuted", "proposed", "rejected"]


class Footnote(BaseModel):
    number: int
    evidence: str
    title: str = Field(description="Blank for Restricted Evidence")
    locator: str
    excerpt: str
    sha256: str
    restricted: bool
    supports: list[str] = Field(description="Claims this Citation supports")
    refutes: list[str] = Field(description="Claims this Citation refutes")


class ReportFinding(BaseModel):
    code: str
    statement: str
    footnotes: list[int] = Field(description="Supporting Citations, by footnote number")
    refuting: list[int] = Field(description="Refuting Citations, by footnote number")


class ReportEvent(BaseModel):
    code: str
    time: datetime = Field(description="Skew applied")
    end_time: datetime | None
    duration_minutes: int | None = Field(description="Whole minutes, for a range")
    description: str
    hosts: list[str]
    skew: str | None = Field(description="Clock Skew applied, for example +3m12s")
    footnotes: list[int]
    uncited: bool = Field(description="No Evidence; never true for a system record")


class Excluded(BaseModel):
    code: str
    reason: ExcludedReason
    detail: str


class Refuting(BaseModel):
    code: str
    count: int
    footnotes: list[int]


class ReportVersion(BaseModel):
    label: str = Field(description="`draft 3`, or `approved v2` while nothing has changed since")
    approved: bool
    approved_by: str | None
    approved_at: datetime | None


class ReportCounts(BaseModel):
    findings: int
    excluded: int
    events: int
    citations: int


class ReportOut(BaseModel):
    incident_code: str
    incident_title: str
    incident_status: IncidentStatus
    opened_at: datetime
    opened_by: str
    contained_at: datetime | None
    summary: str
    version: ReportVersion
    findings: list[ReportFinding]
    events: list[ReportEvent]
    footnotes: list[Footnote]
    excluded: list[Excluded]
    refuting: list[Refuting]
    uncited_events: list[str]
    counts: ReportCounts
    content_sha256: str = Field(description="Hash of the findings, Timeline excerpt and footnotes")


class ReportExportIn(BaseModel):
    format: ReportFormat
