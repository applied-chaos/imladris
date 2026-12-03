from datetime import datetime

from pydantic import BaseModel, Field

from imladris.server.features.citations.schemas import CitationIn, CitationOut
from imladris.server.features.observations.schemas import Confidence
from imladris.server.features.review.models import ReviewState
from imladris.server.features.verdicts.models import VerdictValue


class VerdictIn(BaseModel):
    verdict: VerdictValue
    confidence: int | None = Field(default=None, ge=0, le=100, description="STIX 0-100")
    citations: list[CitationIn] = Field(
        min_length=1, description="Evidence; at least one must support the Verdict"
    )


class VerdictOut(BaseModel):
    code: str
    observation: str
    observation_name: str
    verdict: VerdictValue
    confidence: int | None
    confidence_label: Confidence | None
    review_state: ReviewState
    created_by: str
    created_by_agent: bool
    created_at: datetime
    citations: list[CitationOut]
