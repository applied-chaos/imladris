import uuid
from datetime import datetime
from enum import StrEnum
from typing import Annotated, Literal

from pydantic import BaseModel, Field, StringConstraints

from imladris.server.auth import PrincipalKind
from imladris.server.features.citations.models import Stance
from imladris.server.features.citations.schemas import Sha256
from imladris.server.features.observations.schemas import Confidence
from imladris.server.features.review.models import ReviewState

FindingRef = Annotated[str, StringConstraints(pattern=r"^FD-\d+$")]
CitationTarget = Annotated[str, StringConstraints(pattern=r"^(EVT|EV|RL|FD)-\d+$")]

Kind = Literal[
    "evidence",
    "relationship",
    "finding",
    "event",
    "verdict",
    "reference_link",
    "observation",
    "clock_skew",
]
NodeKey = tuple[Kind, uuid.UUID]


class SupportState(StrEnum):
    SUPPORTED = "supported"
    UNSUPPORTED = "unsupported"
    REFUTED = "refuted"


class Problem(StrEnum):
    NO_EVIDENCE = "no_evidence"
    CYCLE = "cycle"
    REJECTED = "rejected"
    PROPOSED = "proposed"


class FindingCitationIn(BaseModel):
    target: CitationTarget = Field(
        description="Code of Evidence, a Relationship, an Event or a Finding"
    )
    sha256: Sha256 | None = Field(
        default=None, description="SHA-256 of the Evidence when the target is Evidence"
    )
    stance: Stance = Stance.SUPPORTS
    locator: str = Field(default="", max_length=500, description="Line range, offset or record id")
    excerpt: str = Field(default="", max_length=5000)


class FindingIn(BaseModel):
    statement: str = Field(min_length=1, max_length=300)
    narrative: str = Field(default="", max_length=20000)
    confidence: int | None = Field(default=None, ge=0, le=100, description="STIX 0-100")
    citations: list[FindingCitationIn] = []


class FindingPatch(BaseModel):
    statement: str | None = Field(default=None, min_length=1, max_length=300)
    narrative: str | None = Field(default=None, max_length=20000)
    confidence: int | None = Field(default=None, ge=0, le=100)


class FindingCitationOut(BaseModel):
    id: uuid.UUID
    target: str
    kind: Kind
    stance: Stance
    label: str
    note: str = Field(description="What the target itself rests on, e.g. 'cites EV-014'")
    locator: str
    excerpt: str
    sha256: str | None
    restricted: bool = Field(description="Evidence the caller is not named on: details withheld")
    cited_by: str
    cited_at: datetime
    review_state: ReviewState = Field(description="Of the cited claim; Evidence is always accepted")
    author: str = Field(description="Author of the cited claim; who cited it, for Evidence")
    author_kind: PrincipalKind


class SupportNode(BaseModel):
    code: str
    kind: Kind
    label: str
    counted: bool
    end: Problem | Literal["evidence"] | None = Field(
        description="How this branch ends; null when it continues into children"
    )
    children: list["SupportNode"] = []


class SupportProblem(BaseModel):
    kind: Problem
    path: list[str]
    detail: str


class Refutation(BaseModel):
    code: str
    kind: Kind
    label: str


class SupportOut(BaseModel):
    state: SupportState
    supported: bool = Field(description="True only when every counted chain ends in Evidence")
    refuted: bool
    counted_links: int
    problems: list[SupportProblem]
    refuted_by: list[Refutation]
    tree: SupportNode


class FindingSummary(BaseModel):
    code: str
    statement: str
    confidence: int | None
    confidence_label: Confidence | None
    state: SupportState
    supported: bool
    problems: list[Problem]
    why: str | None
    created_by: str
    author_kind: PrincipalKind
    review_state: ReviewState
    updated_at: datetime


class FindingCounts(BaseModel):
    all: int
    supported: int
    unsupported: int
    refuted: int
    cycle: int


class FindingList(BaseModel):
    items: list[FindingSummary]
    counts: FindingCounts


class CitedBy(BaseModel):
    code: str
    statement: str
    stance: Stance


class HistoryEntry(BaseModel):
    occurred_at: datetime
    author: str
    action: str
    entity: str


class FindingDetail(FindingSummary):
    narrative: str
    citations: list[FindingCitationOut]
    cited_by: list[CitedBy]
    history: list[HistoryEntry]
    support: SupportOut
