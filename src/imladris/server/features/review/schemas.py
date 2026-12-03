from datetime import datetime
from typing import Annotated

from pydantic import BaseModel, Field, StringConstraints

from imladris.server.auth import PrincipalKind
from imladris.server.features.citations.models import Stance
from imladris.server.features.findings.schemas import Kind, SupportOut, SupportState
from imladris.server.features.observations.schemas import Confidence
from imladris.server.features.review.models import ReviewKind, ReviewState

ClaimCode = Annotated[str, StringConstraints(pattern=r"^[A-Z]+-\d+$")]


class ReviewIn(BaseModel):
    reason: str = Field(default="", max_length=2000, description="Required to reject")


class BulkAcceptIn(BaseModel):
    codes: list[ClaimCode] = Field(min_length=1, max_length=200)


class ClaimOut(BaseModel):
    code: str
    kind: ReviewKind
    claim: str
    author: str
    author_kind: PrincipalKind
    review_state: ReviewState
    support: SupportState | None = Field(
        description="Null for Observations and Clock Skews: Evidence is not needed to accept them"
    )
    counted_links: int = Field(description="Supporting Citations that count toward support")
    confidence: int | None
    confidence_label: Confidence | None
    proposed_at: datetime
    import_code: str | None = Field(description="The Import that created the claim, if any")


class AgentCount(BaseModel):
    name: str
    count: int


class ImportCount(BaseModel):
    code: str
    count: int


class QueueOut(BaseModel):
    items: list[ClaimOut]
    counts: dict[str, int] = Field(description="Proposed claims per kind, plus `all`")
    agents: list[AgentCount]
    imports: list[ImportCount] = Field(description="Proposed claims per Import")
    without_import: int = Field(description="Proposed claims that no Import created")


class ClaimCitation(BaseModel):
    code: str
    kind: Kind
    stance: Stance
    label: str
    locator: str
    excerpt: str


class ReliantFinding(BaseModel):
    code: str
    statement: str


class ClaimDetail(ClaimOut):
    author_issuer: str | None = Field(
        description="For an Agent author, the human who issued its latest token"
    )
    reviewed_by: str | None
    reviewed_at: datetime | None
    reason: str
    citations: list[ClaimCitation]
    support_detail: SupportOut | None
    relied_on_by: list[ReliantFinding]
