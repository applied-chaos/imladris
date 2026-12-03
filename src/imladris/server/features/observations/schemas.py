import ipaddress
import re
import uuid
from datetime import datetime
from enum import StrEnum
from typing import Annotated, Literal

from pydantic import (
    AwareDatetime,
    BaseModel,
    BeforeValidator,
    ConfigDict,
    Field,
    StringConstraints,
    field_validator,
    model_validator,
)

from imladris.server.auth import PrincipalKind
from imladris.server.features.citations.schemas import CitationIn, CitationOut
from imladris.server.features.imports.schemas import SourceImport
from imladris.server.features.observations.models import Kind
from imladris.server.features.review.models import ReviewState

Text = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=255)]
ObservationCode = Annotated[str, StringConstraints(pattern=r"^[A-Z]{2}-\d+$")]
Sha256 = Annotated[str, StringConstraints(pattern=r"^[0-9a-fA-F]{64}$", to_lower=True)]
Md5 = Annotated[str, StringConstraints(pattern=r"^[0-9a-fA-F]{32}$", to_lower=True)]
Sha1 = Annotated[str, StringConstraints(pattern=r"^[0-9a-fA-F]{40}$", to_lower=True)]
_LABEL = re.compile(r"^(?!-)[a-z0-9_-]{1,63}(?<!-)$")


class HostType(StrEnum):
    PHYSICAL = "physical"
    VIRTUAL = "virtual"
    CONTAINER = "container"
    CLOUD = "cloud"


class Protocol(StrEnum):
    TCP = "tcp"
    UDP = "udp"


class IdentityClass(StrEnum):
    INDIVIDUAL = "individual"
    GROUP = "group"
    SYSTEM = "system"
    ORGANIZATION = "organization"
    CLASS = "class"
    UNSPECIFIED = "unspecified"


class ThreatActorType(StrEnum):
    ACTIVIST = "activist"
    COMPETITOR = "competitor"
    CRIME_SYNDICATE = "crime-syndicate"
    CRIMINAL = "criminal"
    HACKER = "hacker"
    INSIDER_ACCIDENTAL = "insider-accidental"
    INSIDER_DISGRUNTLED = "insider-disgruntled"
    NATION_STATE = "nation-state"
    SENSATIONALIST = "sensationalist"
    SPY = "spy"
    TERRORIST = "terrorist"
    UNKNOWN = "unknown"


class ExposureStatus(StrEnum):
    SUSPECTED = "suspected"
    CONFIRMED = "confirmed"
    EXPLOITED = "exploited"
    REMEDIATED = "remediated"


CveId = Annotated[
    str,
    BeforeValidator(lambda v: v.strip().upper() if isinstance(v, str) else v),
    StringConstraints(pattern=r"^CVE-\d{4}-\d{4,}$"),
]


class _Attrs(BaseModel):
    model_config = ConfigDict(extra="forbid")

    def natural_key(self) -> str:
        raise NotImplementedError

    def display(self) -> str:
        raise NotImplementedError


class HostAttrs(_Attrs):
    kind: Literal[Kind.HOST] = Kind.HOST
    name: Text
    os: str = Field(default="", max_length=255, description="Operating system")
    host_type: HostType | None = None
    first_seen: AwareDatetime | None = None
    last_seen: AwareDatetime | None = None

    def natural_key(self) -> str:
        return self.name.lower()

    def display(self) -> str:
        return self.name


class IpAddressAttrs(_Attrs):
    kind: Literal[Kind.IP_ADDRESS] = Kind.IP_ADDRESS
    address: str = Field(description="IPv4 or IPv6 address, without a prefix length")

    @field_validator("address")
    @classmethod
    def _normalise(cls, v: str) -> str:
        try:
            return str(ipaddress.ip_address(v.strip()))
        except ValueError:
            raise ValueError("Not an IPv4 or IPv6 address") from None

    def natural_key(self) -> str:
        return self.address

    def display(self) -> str:
        return self.address


class DomainNameAttrs(_Attrs):
    kind: Literal[Kind.DOMAIN_NAME] = Kind.DOMAIN_NAME
    name: str = Field(description="DNS name; lower-cased, trailing dot removed")

    @field_validator("name")
    @classmethod
    def _normalise(cls, v: str) -> str:
        name = v.strip().lower().removesuffix(".")
        if not 1 <= len(name) <= 253 or not all(_LABEL.match(p) for p in name.split(".")):
            raise ValueError("Not a valid DNS name")
        return name

    def natural_key(self) -> str:
        return self.name

    def display(self) -> str:
        return self.name


class NetworkAttrs(_Attrs):
    kind: Literal[Kind.NETWORK] = Kind.NETWORK
    cidr: str = Field(description="Address range in CIDR notation; host bits are cleared")

    @field_validator("cidr")
    @classmethod
    def _normalise(cls, v: str) -> str:
        try:
            return str(ipaddress.ip_network(v.strip(), strict=False))
        except ValueError:
            raise ValueError("Not a CIDR range") from None

    def natural_key(self) -> str:
        return self.cidr

    def display(self) -> str:
        return self.cidr


class ServiceAttrs(_Attrs):
    kind: Literal[Kind.SERVICE] = Kind.SERVICE
    protocol: Protocol
    port: int = Field(ge=1, le=65535)
    product: str = Field(default="", max_length=255)
    version: str = Field(default="", max_length=255)
    host: ObservationCode | None = Field(default=None, description="Code of the Host it listens on")

    def natural_key(self) -> str:
        return f"{self.host or '-'}|{self.protocol}|{self.port}"

    def display(self) -> str:
        return f"{self.port}/{self.protocol}"


class FileAttrs(_Attrs):
    kind: Literal[Kind.FILE] = Kind.FILE
    name: str = Field(default="", max_length=255)
    path: str = Field(default="", max_length=1000)
    sha256: Sha256 | None = None
    sha1: Sha1 | None = None
    md5: Md5 | None = None
    size_bytes: int | None = Field(default=None, ge=0)
    host: ObservationCode | None = Field(default=None, description="Code of the Host it was on")

    @model_validator(mode="after")
    def _identifiable(self) -> "FileAttrs":
        if not (self.sha256 or self.path):
            raise ValueError("A File needs a sha256 or a path")
        return self

    def natural_key(self) -> str:
        if self.sha256:
            return self.sha256
        return f"{self.host or '-'}|{self.path}"

    def display(self) -> str:
        return self.name or self.path.replace("\\", "/").rsplit("/", 1)[-1] or str(self.sha256)


class UserAccountAttrs(_Attrs):
    kind: Literal[Kind.USER_ACCOUNT] = Kind.USER_ACCOUNT
    account_type: Text = Field(
        description="STIX account-type-ov value, for example windows-domain, unix, ssh"
    )
    login: Text

    def natural_key(self) -> str:
        return f"{self.account_type.lower()}|{self.login.lower()}"

    def display(self) -> str:
        return self.login


class IdentityAttrs(_Attrs):
    kind: Literal[Kind.IDENTITY] = Kind.IDENTITY
    name: Text
    identity_class: IdentityClass = IdentityClass.UNSPECIFIED

    def natural_key(self) -> str:
        return f"{self.identity_class}|{self.name.lower()}"

    def display(self) -> str:
        return self.name


class ThreatActorAttrs(_Attrs):
    kind: Literal[Kind.THREAT_ACTOR] = Kind.THREAT_ACTOR
    name: Text
    threat_actor_types: list[ThreatActorType] = []

    @field_validator("threat_actor_types")
    @classmethod
    def _unique(cls, v: list[ThreatActorType]) -> list[ThreatActorType]:
        return list(dict.fromkeys(v))

    def natural_key(self) -> str:
        return self.name.lower()

    def display(self) -> str:
        return self.name


class ExposureAttrs(_Attrs):
    kind: Literal[Kind.EXPOSURE] = Kind.EXPOSURE
    target: ObservationCode = Field(description="Code of the Host or Service that is affected")
    vulnerability: CveId | None = Field(
        default=None, description="CVE id of a Vulnerability in Reference Data"
    )
    weakness: str = Field(
        default="",
        max_length=5000,
        description="A weakness described in the Analyst's own words, instead of a Vulnerability",
    )
    status: ExposureStatus = ExposureStatus.SUSPECTED
    confidence: int | None = Field(default=None, ge=0, le=100, description="STIX 0-100")

    @model_validator(mode="after")
    def _one_weakness(self) -> "ExposureAttrs":
        self.weakness = self.weakness.strip()
        if bool(self.vulnerability) == bool(self.weakness):
            raise ValueError("Give either a Vulnerability or a described weakness, not both")
        return self

    def natural_key(self) -> str:
        weak = self.vulnerability or f"weakness:{' '.join(self.weakness.lower().split())}"
        return f"{self.target}|{weak}"

    def display(self) -> str:
        what = self.vulnerability or self.weakness
        what = what if len(what) <= 80 else what[:79] + "…"
        return f"{what} on {self.target}"


ObservationIn = Annotated[
    HostAttrs
    | IpAddressAttrs
    | DomainNameAttrs
    | NetworkAttrs
    | ServiceAttrs
    | FileAttrs
    | UserAccountAttrs
    | IdentityAttrs
    | ThreatActorAttrs
    | ExposureAttrs,
    Field(discriminator="kind"),
]

KIND_MODELS: dict[Kind, type[_Attrs]] = {
    Kind.HOST: HostAttrs,
    Kind.IP_ADDRESS: IpAddressAttrs,
    Kind.DOMAIN_NAME: DomainNameAttrs,
    Kind.NETWORK: NetworkAttrs,
    Kind.SERVICE: ServiceAttrs,
    Kind.FILE: FileAttrs,
    Kind.USER_ACCOUNT: UserAccountAttrs,
    Kind.IDENTITY: IdentityAttrs,
    Kind.THREAT_ACTOR: ThreatActorAttrs,
    Kind.EXPOSURE: ExposureAttrs,
}


class ObservationPatch(BaseModel):
    """Fields to change; any field the Observation's kind does not have is rejected."""

    model_config = ConfigDict(extra="forbid")

    name: str | None = None
    os: str | None = None
    host_type: HostType | None = None
    first_seen: AwareDatetime | None = None
    last_seen: AwareDatetime | None = None
    address: str | None = None
    cidr: str | None = None
    protocol: Protocol | None = None
    port: int | None = None
    product: str | None = None
    version: str | None = None
    host: ObservationCode | None = None
    path: str | None = None
    sha256: str | None = None
    sha1: str | None = None
    md5: str | None = None
    size_bytes: int | None = None
    account_type: str | None = None
    login: str | None = None
    identity_class: IdentityClass | None = None
    threat_actor_types: list[ThreatActorType] | None = None
    target: ObservationCode | None = None
    vulnerability: str | None = None
    weakness: str | None = None
    status: ExposureStatus | None = None
    confidence: int | None = None


Attributes = dict[str, str | int | list[str] | None]


class ObservationOut(BaseModel):
    code: str
    kind: Kind
    name: str
    attributes: Attributes
    created_by: str
    author_kind: PrincipalKind
    review_state: ReviewState
    created_at: datetime
    updated_at: datetime
    relationships: int
    merged_into: str | None = Field(
        default=None, description="Code of the surviving Observation if this is a Merge tombstone"
    )
    source_import: SourceImport | None = Field(
        default=None, description="The Import that created it; null for manual entry"
    )


class RelationshipTypeOut(BaseModel):
    name: str
    description: str
    pairs: list[tuple[Kind, Kind]] | None = Field(description="Valid (source, target); null: any")


class Confidence(StrEnum):
    NONE = "none"
    LOW = "low"
    MED = "med"
    HIGH = "high"


def confidence_label(value: int | None) -> Confidence | None:
    """STIX 2.1 confidence scale: None 0, Low 1-29, Med 30-69, High 70-100."""
    if value is None:
        return None
    if value == 0:
        return Confidence.NONE
    if value < 30:
        return Confidence.LOW
    if value < 70:
        return Confidence.MED
    return Confidence.HIGH


class RelationshipIn(BaseModel):
    type: Annotated[str, StringConstraints(pattern=r"^[a-z0-9]+(-[a-z0-9]+)*$")]
    source: ObservationCode
    target: ObservationCode
    start_time: AwareDatetime | None = None
    stop_time: AwareDatetime | None = None
    confidence: int | None = Field(default=None, ge=0, le=100, description="STIX 0-100")
    description: str = Field(default="", max_length=5000)
    citations: list[CitationIn] = []

    @model_validator(mode="after")
    def _window(self) -> "RelationshipIn":
        if self.start_time and self.stop_time and self.stop_time < self.start_time:
            raise ValueError("stop_time is before start_time")
        return self


class RelationshipRef(BaseModel):
    code: str
    kind: Kind
    name: str


class RelationshipOut(BaseModel):
    code: str
    type: str
    source: RelationshipRef
    target: RelationshipRef
    start_time: datetime | None
    stop_time: datetime | None
    confidence: int | None
    confidence_label: Confidence | None
    description: str
    created_by: str
    author_kind: PrincipalKind
    review_state: ReviewState
    created_at: datetime
    citations: list[CitationOut]


class ObservationDetail(ObservationOut):
    outgoing: list[RelationshipOut]
    incoming: list[RelationshipOut]
    citations: list[CitationOut] = Field(description="Evidence cited for the Observation itself")


class Resolution(StrEnum):
    SURVIVOR = "survivor"
    ABSORBED = "absorbed"
    BOTH = "both"


class FieldState(StrEnum):
    IDENTICAL = "identical"
    SURVIVOR_ONLY = "survivor_only"
    ABSORBED_ONLY = "absorbed_only"
    CONFLICT = "conflict"


class MergeIn(BaseModel):
    into: ObservationCode = Field(description="Code of the Observation that survives")
    resolutions: dict[str, Resolution] = Field(
        default={}, description="Which value to keep for each conflicting field"
    )
    citations: list[CitationIn] = Field(
        min_length=1, description="Evidence for the duplicate-of Relationship; all must support"
    )


class MergeFieldOut(BaseModel):
    field: str
    survivor: str | int | list[str] | None
    absorbed: str | int | list[str] | None
    state: FieldState


class MergeCollisionOut(BaseModel):
    absorbed: str
    survivor: str


class MergeMoveOut(BaseModel):
    name: str
    label: str
    count: int
    collisions: list[MergeCollisionOut] = Field(
        default=[], description="Records that already exist on the survivor and merge into it"
    )


class ProposedMove(BaseModel):
    code: str
    author: str
    author_kind: PrincipalKind


class MergePreviewOut(BaseModel):
    survivor: ObservationOut
    absorbed: ObservationOut
    fields: list[MergeFieldOut]
    moves: list[MergeMoveOut]
    proposed: list[ProposedMove] = Field(
        description="Moving claims still awaiting review; a Merge keeps their Review State"
    )


class MergeOut(BaseModel):
    id: uuid.UUID
    absorbed: str
    survivor: ObservationOut
    duplicate_of: RelationshipOut
    moves: list[MergeMoveOut]


class MergeRecordOut(BaseModel):
    id: uuid.UUID
    survivor: str
    absorbed: str
    duplicate_of: str
    merged_by: str
    merged_at: datetime
    reversed: bool
    reversed_by: str | None
    reversed_at: datetime | None
