from datetime import datetime
from enum import StrEnum
from typing import Annotated, Literal

from pydantic import BaseModel, Field

from imladris.server.features.incidents.models import IncidentStatus

Years = Literal[1, 2, 3, 5]
IncidentCode = Annotated[str, Field(pattern=r"^INC-\d+$")]


class PurgeState(StrEnum):
    NOT_YET = "not_yet"
    ELIGIBLE = "eligible"
    PURGED = "purged"


class RetentionOut(BaseModel):
    years: Years
    closed_at: datetime
    expires_at: datetime
    set_by: str


class ClosedIncidentOut(BaseModel):
    code: str
    title: str
    status: IncidentStatus
    closed_at: datetime
    set_by: str
    years: Years
    expires_at: datetime
    purge: PurgeState


class ManifestEntryOut(BaseModel):
    code: str = Field(description="Evidence code in the purged Incident")
    sha256: str
    size_bytes: int
    stored: bool = Field(description="False for external Evidence, which has no bytes here")


class TombstoneOut(BaseModel):
    code: str
    title: str
    opened_at: datetime
    closed_at: datetime
    purged_at: datetime
    purged_by: str
    retention_years: Years
    retention_set_by: str
    expires_at: datetime
    manifest: list[ManifestEntryOut]
    manifest_sha256: str
    bytes_removed: bool = Field(description="False until the stored bytes are gone")


class RetentionOverviewOut(BaseModel):
    default_years: Years
    allowed_years: list[Years]
    closed: list[ClosedIncidentOut] = Field(description="Closed Incidents and purged ones")
    tombstones: list[TombstoneOut] = Field(description="Newest purge first")


class DefaultIn(BaseModel):
    years: Years = Field(description="Applies to Incidents closed afterwards")


class CountOut(BaseModel):
    label: str
    count: int


class PurgePreviewOut(BaseModel):
    code: str
    title: str
    closed_at: datetime
    expires_at: datetime
    eligible: bool
    evidence_items: int = Field(description="Evidence with stored bytes")
    evidence_bytes: int
    case_data: list[CountOut]
    manifest_hashes: int
    manifest_sha256: str


class PurgeIn(BaseModel):
    confirm: str = Field(description="The Incident code, typed exactly")
