import re
import uuid
from datetime import UTC, datetime
from typing import Annotated, Literal
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

from pydantic import AfterValidator, AwareDatetime, BaseModel, Field, StringConstraints

from imladris.server.features.citations.schemas import CitationIn
from imladris.server.features.events.models import (
    EventKind,
    ExportFormat,
    Precision,
)
from imladris.server.features.review.models import ReviewState

EventCode = Annotated[str, StringConstraints(pattern=r"^EVT-\d+$")]
ObservationCode = Annotated[str, StringConstraints(pattern=r"^[A-Z]{2}-\d+$")]
Ref = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=100)]

COLUMNS: dict[str, str] = {
    "time": "Time",
    "precision": "Precision",
    "event": "Event",
    "description": "Description",
    "host": "Host",
    "user_account": "User Account",
    "threat_actor": "Threat Actor",
    "attack_pattern": "Attack Pattern",
    "author": "Author",
    "recorded_at": "Recorded at",
    "citations": "Citations",
    "review_state": "Review State",
    "import": "Import",
}
DEFAULT_COLUMNS = ["time", "precision", "event", "description", "host", "citations", "review_state"]
_OFFSET = re.compile(r"^[+-]\d{2}:\d{2}$")


def _utc(value: datetime) -> datetime:
    return value.astimezone(UTC)


def _zone(value: str) -> str:
    if value == "UTC" or _OFFSET.match(value):
        return value
    try:
        ZoneInfo(value)
    except (ZoneInfoNotFoundError, ValueError, OSError):
        raise ValueError("source_zone is UTC, an offset such as +02:00, or an IANA zone") from None
    return value


def normalise_columns(columns: list[str]) -> list[str]:
    """Time is always shown and always first; the rest keep their order."""
    unknown = [c for c in columns if c not in COLUMNS]
    if unknown:
        raise ValueError(f"Unknown column: {unknown[0]}")
    if len(set(columns)) != len(columns):
        raise ValueError("Columns must not repeat")
    return ["time", *(c for c in columns if c != "time")]


Columns = Annotated[list[str], AfterValidator(normalise_columns)]
UtcTime = Annotated[AwareDatetime, AfterValidator(_utc)]
SourceZone = Annotated[str, AfterValidator(_zone)]


class EventIn(BaseModel):
    kind: EventKind = EventKind.OTHER
    description: str = Field(min_length=1, max_length=2000)
    time: UtcTime = Field(description="When it happened, UTC, as the source clock recorded it")
    end_time: UtcTime | None = Field(default=None, description="Set for a range")
    precision: Precision = Precision.SECOND
    original_timestamp: str = Field(
        default="", max_length=200, description="As found in the source"
    )
    source_zone: SourceZone = "UTC"
    observations: list[ObservationCode] = Field(default_factory=list)
    threat_actors: list[Ref] = Field(default_factory=list)
    attack_patterns: list[Ref] = Field(default_factory=list)
    citations: list[CitationIn] = Field(default_factory=list)


class EventPatch(BaseModel):
    kind: EventKind | None = None
    description: str | None = Field(default=None, min_length=1, max_length=2000)
    time: UtcTime | None = None
    end_time: UtcTime | None = None
    precision: Precision | None = None
    original_timestamp: str | None = Field(default=None, max_length=200)
    source_zone: SourceZone | None = None
    observations: list[ObservationCode] | None = None
    threat_actors: list[Ref] | None = None
    attack_patterns: list[Ref] | None = None


class EventCitationOut(BaseModel):
    id: uuid.UUID
    evidence: str
    sha256: str
    restricted: bool = Field(description="True when the reader may not see the Evidence content")
    evidence_title: str
    stance: Literal["supports", "refutes"]
    locator: str
    excerpt: str
    cited_by: str
    cited_at: datetime


class ObservationRef(BaseModel):
    code: str
    kind: str
    name: str


class SkewOut(BaseModel):
    code: str
    review_state: ReviewState
    host: ObservationRef
    offset_seconds: int
    label: str = Field(description="For example +3m12s")
    note: str
    evidence: list[str]
    recorded_by: str
    recorded_at: datetime


class EventOut(BaseModel):
    code: str
    kind: EventKind
    description: str
    time: datetime = Field(description="Skew applied")
    end_time: datetime | None
    recorded_time: datetime = Field(description="As the source clock recorded it, no skew")
    precision: Precision
    original_timestamp: str
    source_zone: str
    skew: SkewOut | None
    other_skew_hosts: list[str] = Field(
        description="Other linked Hosts with a Clock Skew; the lowest Host code's Skew is applied"
    )
    hosts: list[ObservationRef]
    user_accounts: list[ObservationRef]
    observations: list[ObservationRef] = Field(description="Every linked Observation")
    threat_actors: list[str]
    attack_patterns: list[str]
    author: str
    recorded_at: datetime
    citation_count: int
    uncited: bool = Field(description="No Evidence; never true for a system record")
    system: bool = Field(description="Recorded by imladris, e.g. an Incident Status change")
    review_state: ReviewState
    import_code: str | None


class EventDetail(EventOut):
    citations: list[EventCitationOut]


class ColumnOut(BaseModel):
    key: str
    label: str


class TimelineOut(BaseModel):
    total: int = Field(description="Events in the Incident, before filtering")
    matched: int
    uncited: int = Field(description="Matched Events without Evidence")
    columns: list[ColumnOut] = Field(description="The columns shown, in order")
    available_columns: list[ColumnOut]
    events: list[EventOut]


class TimelineFilter(BaseModel):
    review_state: list[ReviewState] = Field(default_factory=list)
    host: list[ObservationCode] = Field(default_factory=list)
    user_account: list[ObservationCode] = Field(default_factory=list)
    time_from: UtcTime | None = Field(default=None, description="Skew-applied, UTC")
    time_to: UtcTime | None = None
    kind: EventKind | None = None
    text: str = ""
    threat_actor: str = ""
    attack_pattern: str = ""
    author: str = ""
    citations: Literal["all", "cites", "without"] = "all"
    observation: list[ObservationCode] = Field(
        default_factory=list, description="Linked to any of these Observations"
    )


class SavedFilterIn(BaseModel):
    name: str = Field(min_length=1, max_length=100)
    filters: TimelineFilter = Field(default_factory=TimelineFilter)
    columns: Columns = Field(default_factory=lambda: list(DEFAULT_COLUMNS))


class SavedFilterOut(BaseModel):
    id: uuid.UUID
    name: str
    filters: TimelineFilter
    columns: list[str]
    saved_by: str
    saved_at: datetime


class ExportIn(BaseModel):
    format: ExportFormat
    filters: TimelineFilter = Field(default_factory=TimelineFilter)
    columns: Columns = Field(default_factory=lambda: list(DEFAULT_COLUMNS))
    include_original: bool = False
    include_citations: bool = True
    include_proposed: bool = Field(
        default=True, description="False drops proposed Events even if the filter allows them"
    )


class ExportOut(BaseModel):
    id: uuid.UUID
    format: ExportFormat
    sha256: str
    size_bytes: int
    event_count: int
    exported_by: str
    exported_at: datetime


class SkewIn(BaseModel):
    offset_seconds: int = Field(
        description="Seconds to add to the Host's recorded times", ge=-604800, le=604800
    )
    note: str = Field(default="", max_length=1000)
    citations: list[CitationIn] = Field(min_length=1, description="Evidence backing the skew")
