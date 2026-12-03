"""The Import Bundle (ADR 0005): the only bulk contract. Clients parse raw artefacts into this
shape and the server validates and applies it; the published schema is import-bundle.schema.json.
"""

import json
from typing import Annotated, Any, Literal, NewType

from pydantic import (
    AfterValidator,
    AwareDatetime,
    BaseModel,
    ConfigDict,
    Field,
    StringConstraints,
    ValidationError,
)

from imladris.server.codes import as_record_code
from imladris.server.features.citations.models import Stance
from imladris.server.features.citations.schemas import CitationIn, Sha256
from imladris.server.features.events.schemas import EventIn
from imladris.server.features.imports.models import RecordType
from imladris.server.features.reference_data.models import LinkType
from imladris.server.features.review.models import ReviewState
from imladris.server.features.verdicts.models import VerdictValue

BUNDLE_VERSION = "1.2"
SUPPORTED_VERSIONS = frozenset({"1.0", BUNDLE_VERSION})

BundleId = NewType("BundleId", str)


def _not_a_code(value: str) -> str:
    if as_record_code(value):
        raise ValueError("A bundle id must not look like a record code such as HO-001")
    return value


LocalId = Annotated[
    BundleId,
    StringConstraints(pattern=r"^[A-Za-z0-9][A-Za-z0-9_.:-]{0,63}$"),
    AfterValidator(_not_a_code),
    Field(description="Bundle-local id; letters, digits and _ . : -, not shaped like a code"),
]
Ref = Annotated[str, StringConstraints(min_length=1, max_length=64)]
Reviewed = Annotated[
    ReviewState,
    Field(
        description="Review State the claim had where it was exported. Only a human Import "
        "can set `proposed` or `rejected`; an Agent's Import always starts claims proposed."
    ),
]


class _Strict(BaseModel):
    model_config = ConfigDict(extra="forbid")


OBSERVATION_REFERENCES = ("host", "target")


class ObservationRecord(_Strict):
    type: Literal["observation"]
    id: LocalId
    data: dict[str, Any] = Field(
        description="Attributes exactly as POST /observations accepts them, `kind` included. "
        "`host` (Service, File) and `target` (Exposure) may name another record by its id."
    )
    citations: list[CitationIn] = Field(
        default=[], description="Evidence cited for the Observation itself"
    )

    def references(self) -> dict[str, str]:
        """The `host` or `target` attributes, which name another Observation."""
        return {k: v for k in OBSERVATION_REFERENCES if isinstance(v := self.data.get(k), str)}


class _Claim(_Strict):
    review_state: Reviewed = ReviewState.ACCEPTED


class RelationshipRecord(_Claim):
    type: Literal["relationship"]
    id: LocalId
    relationship_type: Annotated[str, StringConstraints(pattern=r"^[a-z0-9]+(-[a-z0-9]+)*$")]
    source: Ref = Field(description="An Observation record id or code")
    target: Ref = Field(description="An Observation record id or code")
    start_time: AwareDatetime | None = None
    stop_time: AwareDatetime | None = None
    confidence: int | None = Field(default=None, ge=0, le=100, description="STIX 0-100")
    description: str = Field(default="", max_length=5000)
    citations: list[CitationIn] = []


class EventRecord(EventIn):
    model_config = ConfigDict(extra="forbid")

    type: Literal["event"]
    id: LocalId
    observations: list[Ref] = Field(default_factory=list, description="Observation ids or codes")
    review_state: Reviewed = ReviewState.ACCEPTED


class FindingCitation(_Strict):
    target: Ref = Field(
        description="A Relationship, Event or Finding record id, or the code of any record "
        "(EV-, RL-, EVT-, FD-) already in the Incident"
    )
    sha256: Sha256 | None = Field(
        default=None, description="SHA-256 of the Evidence when the target is an EV- code"
    )
    stance: Stance = Stance.SUPPORTS
    locator: str = Field(default="", max_length=500)
    excerpt: str = Field(default="", max_length=5000)


class FindingRecord(_Claim):
    type: Literal["finding"]
    id: LocalId
    statement: str = Field(min_length=1, max_length=300)
    narrative: str = Field(default="", max_length=20000)
    confidence: int | None = Field(default=None, ge=0, le=100, description="STIX 0-100")
    citations: list[FindingCitation] = []


class VerdictRecord(_Claim):
    type: Literal["verdict"]
    id: LocalId
    observation: Ref = Field(description="An Observation record id or code")
    verdict: VerdictValue
    confidence: int | None = Field(default=None, ge=0, le=100, description="STIX 0-100")
    citations: list[CitationIn] = Field(min_length=1)


class ClockSkewRecord(_Strict):
    type: Literal["clock_skew"]
    id: LocalId
    host: Ref = Field(description="A Host record id or code")
    offset_seconds: int = Field(ge=-604800, le=604800)
    note: str = Field(default="", max_length=1000)
    citations: list[CitationIn] = Field(min_length=1, description="Evidence backing the skew")


class ReferenceLinkRecord(_Claim):
    type: Literal["reference_link"]
    id: LocalId
    link_type: LinkType
    source: Ref = Field(description="An Observation, Event or Finding record id or code")
    reference: Ref = Field(description="A REF- code or ATT&CK id in Reference Data")
    confidence: int | None = Field(default=None, ge=0, le=100, description="STIX 0-100")
    description: str = Field(default="", max_length=5000)
    citations: list[CitationIn] = []


RecordIn = (
    ObservationRecord
    | RelationshipRecord
    | EventRecord
    | FindingRecord
    | VerdictRecord
    | ClockSkewRecord
    | ReferenceLinkRecord
)
BundleRecord = Annotated[RecordIn, Field(discriminator="type")]


class BundleIn(_Strict):
    """An Import Bundle. Evidence bytes are uploaded separately; a bundle cites Evidence by
    code and SHA-256."""

    bundle_version: str = Field(description=f"Currently {BUNDLE_VERSION}")
    source: Annotated[
        str, StringConstraints(strip_whitespace=True, min_length=1, max_length=200)
    ] = Field(description="Where the data came from, for example `EDR export` or `nmap scan`")
    records: list[BundleRecord]


class BundleError(Exception):
    """The bundle does not parse; `problems` name the record or line at fault."""

    def __init__(self, problems: list[str]) -> None:
        super().__init__("; ".join(problems))
        self.problems = problems


_TAGS = {t.value for t in RecordType}


def _validate(data: Any, line_numbers: list[int] | None = None) -> BundleIn:
    version = data.get("bundle_version") if isinstance(data, dict) else None
    if isinstance(version, str) and version not in SUPPORTED_VERSIONS:
        wanted = ", ".join(sorted(SUPPORTED_VERSIONS))
        raise BundleError(
            [f"bundle_version {version} is not supported; this server reads {wanted}"]
        )
    raw_records = data.get("records", []) if isinstance(data, dict) else []
    ids = [str(r.get("id", "")) if isinstance(r, dict) else "" for r in raw_records]
    try:
        return BundleIn.model_validate(data)
    except ValidationError as exc:
        problems = []
        for err in exc.errors(include_url=False, include_context=False):
            loc = err["loc"]
            if len(loc) >= 2 and loc[0] == "records" and isinstance(loc[1], int):
                index = loc[1]
                where = f"record {ids[index]}" if ids[index] else f"record #{index + 1}"
                if line_numbers:
                    where = f"line {line_numbers[index]}, {where}"
                field = ".".join(str(p) for p in loc[2:] if p not in _TAGS)
            else:
                where, field = "bundle", ".".join(str(p) for p in loc)
            problems.append(f"{where}: {field + ': ' if field else ''}{err['msg']}")
        raise BundleError(problems) from exc


def parse_bundle(raw: bytes, content_type: str | None) -> BundleIn:
    """Parse JSON or NDJSON bytes into a validated bundle; raises BundleError."""
    ndjson = bool(content_type and "ndjson" in content_type.lower())
    try:
        text = raw.decode("utf-8")
    except UnicodeDecodeError:
        raise BundleError(["The bundle is not UTF-8 text"]) from None
    if not ndjson:
        try:
            return _validate(json.loads(text))
        except json.JSONDecodeError as exc:
            raise BundleError([f"Not valid JSON: {exc.msg} at line {exc.lineno}"]) from None
    lines = [(n, line) for n, line in enumerate(text.splitlines(), 1) if line.strip()]
    if not lines:
        raise BundleError(["The bundle is empty"])
    parsed: list[Any] = []
    for number, line in lines:
        try:
            parsed.append(json.loads(line))
        except json.JSONDecodeError as exc:
            raise BundleError([f"line {number}: not valid JSON: {exc.msg}"]) from None
    header = parsed[0]
    if not isinstance(header, dict):
        raise BundleError(["line 1: the header must be a JSON object"])
    return _validate({**header, "records": parsed[1:]}, [n for n, _ in lines[1:]])


def schema_text() -> str:
    """The published JSON Schema, as committed in import-bundle.schema.json."""
    return json.dumps(BundleIn.model_json_schema(), indent=2, sort_keys=True) + "\n"


if __name__ == "__main__":
    print(schema_text(), end="")
