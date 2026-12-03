from datetime import datetime
from typing import Annotated, Literal

from pydantic import AwareDatetime, BaseModel, Field, StringConstraints

from imladris.server.blobs import SHA256_PATTERN
from imladris.server.features.evidence.models import CustodyAction, EvidenceType, Storage

Sha256 = Annotated[str, StringConstraints(pattern=SHA256_PATTERN, to_lower=True)]
Title = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)]
EvidenceCode = Annotated[str, StringConstraints(pattern=r"^EV-\d+$")]
Provenance = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=500)]


class EvidenceMeta(BaseModel):
    """What the collector records about an item, whether uploaded or registered by hash."""

    title: Title
    type: EvidenceType
    description: str = Field(default="", max_length=10_000)
    source_system: Provenance = Field(description="Where it was taken from")
    collection_method: Provenance = Field(description="How it was collected")
    collected_at: AwareDatetime
    collected_by: str | None = Field(
        default=None, description="Username of the collector; defaults to the caller"
    )
    supersedes: EvidenceCode | None = Field(
        default=None, description="Code of the Evidence in this Incident that this item replaces"
    )
    restricted_to: list[str] = Field(
        default_factory=list,
        description=(
            "Usernames of the named members who may see the content. Empty: not restricted. "
            "The person saving it and the collector are always named."
        ),
    )


class EvidenceRegister(EvidenceMeta):
    """Register a large item by hash and external location, without uploading it."""

    sha256: Sha256
    size_bytes: int = Field(ge=0)
    external_location: str = Field(min_length=1, max_length=1000)
    filename: str | None = Field(default=None, max_length=255)


class EvidenceOut(BaseModel):
    """An item as seen by someone who may see its content."""

    view: Literal["full"] = "full"
    code: str
    title: str
    type: EvidenceType
    description: str
    filename: str | None
    sha256: str
    size_bytes: int
    storage: Storage
    external_location: str | None
    source_system: str
    collection_method: str
    collected_at: datetime
    collected_by: str
    saved_by: str
    saved_at: datetime
    supersedes: str | None
    superseded_by: list[str]
    redacted_from: str | None
    redacted_copies: list[str]
    custody_entries: int
    cited_by: int = Field(description="Live Citations of this item by claims in the Incident")
    restricted: bool
    named_members: list[str] = Field(description="Empty unless the item is restricted")


class RestrictedEvidenceOut(BaseModel):
    """A Restricted item as seen by a member who is not named: it exists, and its hash."""

    view: Literal["restricted"] = "restricted"
    code: str
    sha256: str
    size_bytes: int
    collected_at: datetime
    collected_by: str
    supersedes: str | None
    superseded_by: list[str]
    redacted_from: str | None
    redacted_copies: list[str]
    custody_entries: int
    cited_by: int = Field(description="Live Citations of this item by claims in the Incident")
    leads: list[str] = Field(description="Leads of the Incident, who can grant access")
    named_members: list[str] = Field(description="Filled in only for a Lead, who manages access")


EvidenceView = Annotated[EvidenceOut | RestrictedEvidenceOut, Field(discriminator="view")]


class Restriction(BaseModel):
    """Who may see a Restricted item's content."""

    named_members: list[str] = Field(
        min_length=1, description="Usernames; each must be a member of the Incident"
    )


class CustodyEntryOut(BaseModel):
    number: int = Field(description="Position in this item's Chain of Custody, from 1")
    occurred_at: datetime
    action: CustodyAction
    by: str
    detail: str
    hash_verified: bool


class CustodyRecord(BaseModel):
    """A transfer or export of an item, appended to its Chain of Custody."""

    action: CustodyAction = Field(description="`transferred` or `exported`")
    detail: str = Field(min_length=1, max_length=2000, description="Reason, recipient or route")
    sha256: Sha256 | None = Field(
        default=None, description="Hash of the copy handed over; the server checks it matches"
    )


class Preview(BaseModel):
    filename: str | None
    start: int = Field(description="Number of the first line returned, from 1")
    lines: list[str]
    total_lines: int


class Verification(BaseModel):
    sha256: str
    matches: bool
    checked_at: datetime
