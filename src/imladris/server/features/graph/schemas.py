from datetime import datetime
from enum import StrEnum

from pydantic import BaseModel, Field

from imladris.server.auth import PrincipalKind
from imladris.server.features.citations.models import Stance
from imladris.server.features.observations.models import Kind
from imladris.server.features.observations.schemas import Confidence
from imladris.server.features.review.models import ReviewState
from imladris.server.features.verdicts.models import VerdictValue


class GraphVerdict(BaseModel):
    code: str
    verdict: VerdictValue
    review_state: ReviewState
    confidence: int | None
    confidence_label: Confidence | None
    created_by: str
    created_by_agent: bool


class ReviewFilter(StrEnum):
    ACCEPTED = "accepted"
    INCLUDE_PROPOSED = "include_proposed"


class GraphNode(BaseModel):
    code: str
    kind: Kind
    name: str
    author_kind: PrincipalKind
    review_state: ReviewState = Field(description="`proposed` nodes are drawn dashed")
    depth: int = Field(description="Hops from the root; 0 is the root")
    hidden_neighbours: int = Field(description="Neighbours (after filters) not in the view")
    verdicts: list[GraphVerdict] = Field(default=[], description="Live Verdicts on the Observation")


class GraphCitation(BaseModel):
    id: str
    evidence: str
    evidence_title: str | None = Field(description="Null when the Evidence is Restricted to you")
    restricted: bool
    stance: Stance
    locator: str
    excerpt: str


class GraphEdge(BaseModel):
    code: str
    type: str
    source: str
    target: str
    start_time: datetime | None
    stop_time: datetime | None
    confidence: int | None
    confidence_label: Confidence | None
    description: str
    created_by: str
    author_kind: PrincipalKind
    review_state: ReviewState = Field(description="`proposed` edges are drawn dashed")
    citations: list[GraphCitation]


class GraphOut(BaseModel):
    root: str
    depth: int
    nodes: list[GraphNode]
    edges: list[GraphEdge]
    total_observations: int
    next_hop_adds: int = Field(description="Nodes one more hop from the root would add")
    available_types: list[str] = Field(description="Relationship types in this Incident")
