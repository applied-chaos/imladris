import re
import uuid
from datetime import datetime
from typing import Annotated, Any

from pydantic import (
    BaseModel,
    ConfigDict,
    Field,
    StringConstraints,
    model_validator,
)

from imladris.server.features.citations.schemas import CitationIn, CitationOut
from imladris.server.features.observations.schemas import Confidence, CveId
from imladris.server.features.reference_data.models import (
    LinkType,
    ProposalAction,
    ProposalState,
    RefKind,
    SourceType,
)
from imladris.server.features.review.models import ReviewState

Name = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=255)]
RefCode = Annotated[str, StringConstraints(pattern=r"^REF-(TA|IS|AP|VU)-\d+$")]
AttackId = Annotated[str, StringConstraints(pattern=r"^T\d{4}(\.\d{3})?$")]
LinkCode = Annotated[str, StringConstraints(pattern=r"^RL-\d+$")]
CLAIM_CODE = re.compile(r"^[A-Z]{2,3}-\d+$")


class ExternalReference(BaseModel):
    model_config = ConfigDict(extra="forbid")

    source: str = Field(max_length=255)
    external_id: str = Field(default="", max_length=255)
    url: str = Field(default="", max_length=2000)
    description: str = Field(default="", max_length=2000)


class RefAttributes(BaseModel):
    """Per-kind facts; a field that does not apply to the item's kind is rejected."""

    model_config = ConfigDict(extra="forbid")

    aliases: list[str] | None = None
    motivation: str | None = None
    threat_actor_types: list[str] | None = None
    tactics: list[str] | None = None
    platforms: list[str] | None = None
    cvss_score: float | None = Field(default=None, ge=0, le=10)
    published: str | None = None
    products: list[str] | None = None
    external_references: list[ExternalReference] | None = None


APPLIES: dict[RefKind, frozenset[str]] = {
    RefKind.THREAT_ACTOR: frozenset(
        {"aliases", "motivation", "threat_actor_types", "external_references"}
    ),
    RefKind.INTRUSION_SET: frozenset({"aliases", "motivation", "external_references"}),
    RefKind.ATTACK_PATTERN: frozenset({"tactics", "platforms", "external_references"}),
    RefKind.VULNERABILITY: frozenset(
        {"cvss_score", "published", "products", "external_references"}
    ),
}


class ReferenceIn(BaseModel):
    kind: RefKind
    name: Name
    external_id: str | None = Field(
        default=None, description="ATT&CK id (T1110.003) or CVE id; required for those kinds"
    )
    description: str = Field(default="", max_length=20_000)
    attributes: RefAttributes = RefAttributes()

    @model_validator(mode="after")
    def _valid(self) -> "ReferenceIn":
        given = self.attributes.model_dump(exclude_none=True)
        foreign = sorted(set(given) - APPLIES[self.kind])
        if foreign:
            raise ValueError(f"A {self.kind.value} has no {', '.join(foreign)}")
        ext = (self.external_id or "").strip()
        if self.kind == RefKind.ATTACK_PATTERN:
            if not re.fullmatch(r"T\d{4}(\.\d{3})?", ext):
                raise ValueError("An Attack Pattern needs an ATT&CK id such as T1110.003")
        elif self.kind == RefKind.VULNERABILITY:
            ext = ext.upper()
            if not re.fullmatch(r"CVE-\d{4}-\d{4,}", ext):
                raise ValueError("A Vulnerability needs a CVE id such as CVE-2020-0796")
            self.name = ext
        elif ext:
            raise ValueError(f"A {self.kind.value} has no external id")
        self.external_id = ext or None
        return self


class ReferencePatch(BaseModel):
    model_config = ConfigDict(extra="forbid")

    name: Name | None = None
    description: str | None = Field(default=None, max_length=20_000)
    attributes: RefAttributes | None = Field(
        default=None, description="Fields given replace the stored values; others are kept"
    )


class ReferenceOut(BaseModel):
    code: str
    kind: RefKind
    name: str
    external_id: str | None
    description: str
    attributes: dict[str, Any]
    updated_at: datetime
    created_by: str
    attack_patterns: int = Field(description="Attack Patterns this item `uses`")
    incidents: int = Field(description="Incidents the caller can open that link to this item")


class SyncOut(BaseModel):
    source: str
    at: datetime
    counts: dict[str, int]


class ReferenceList(BaseModel):
    can_edit: bool = Field(description="Leads and Admins change Reference Data directly")
    can_propose: bool = Field(description="Analysts propose changes for review")
    items: list[ReferenceOut]
    total: int
    counts: dict[RefKind, int]
    last_sync: SyncOut | None


class ReferenceRelated(BaseModel):
    code: str
    kind: RefKind
    name: str
    external_id: str | None


class IncidentLinkOut(BaseModel):
    incident: str
    link: LinkCode
    type: LinkType
    source: str
    source_name: str
    review_state: ReviewState
    created_by: str
    confidence: int | None
    confidence_label: Confidence | None


class HistoryOut(BaseModel):
    at: datetime
    by: str
    text: str


class ReferenceDetail(ReferenceOut):
    uses: list[ReferenceRelated]
    used_by: list[ReferenceRelated]
    attributed_to: list[ReferenceRelated]
    linked_in: list[IncidentLinkOut]
    hidden_incidents: int = Field(description="Incidents the caller cannot open; a count only")
    history: list[HistoryOut]


class RelatedIn(BaseModel):
    type: LinkType
    target: RefCode | AttackId | CveId


class ImportOut(BaseModel):
    source: str
    counts: dict[str, int]
    skipped: int = Field(description="Objects ignored: revoked, deprecated or of another type")


class LinkIn(BaseModel):
    type: LinkType
    source: str = Field(
        pattern=r"^[A-Z]{2,3}-\d+$", description="Code of the Observation, Finding or Event"
    )
    reference: RefCode | AttackId = Field(description="REF- code or ATT&CK id")
    confidence: int | None = Field(default=None, ge=0, le=100, description="STIX 0-100")
    description: str = Field(default="", max_length=5000)
    citations: list[CitationIn] = []


class LinkOut(BaseModel):
    code: str
    type: LinkType
    source_type: SourceType
    source: str
    source_name: str
    reference: ReferenceRelated
    confidence: int | None
    confidence_label: Confidence | None
    description: str
    review_state: ReviewState
    created_by: str
    created_at: datetime
    citations: list[CitationOut]


class ProposalIn(BaseModel):
    action: ProposalAction
    reference: RefCode | AttackId | CveId | None = Field(
        default=None, description="Item to change; required for an edit"
    )
    create: ReferenceIn | None = None
    edit: ReferencePatch | None = None

    @model_validator(mode="after")
    def _matches_action(self) -> "ProposalIn":
        if self.action == ProposalAction.CREATE:
            if self.create is None or self.edit is not None or self.reference is not None:
                raise ValueError("A create proposal carries `create` only")
        elif self.edit is None or self.reference is None or self.create is not None:
            raise ValueError("An edit proposal carries `reference` and `edit` only")
        return self


class ProposalOut(BaseModel):
    id: uuid.UUID
    action: ProposalAction
    state: ProposalState
    kind: RefKind
    name: str
    reference: str | None = Field(
        description="Code of the item being changed or, once accepted, added"
    )
    change: dict[str, Any]
    proposed_by: str
    proposed_at: datetime
    reviewed_by: str | None
    reason: str


class RejectIn(BaseModel):
    reason: str = Field(min_length=1, max_length=2000)
