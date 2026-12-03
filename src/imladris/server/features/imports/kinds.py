"""What each Import record type is stored as, so a new type is one entry here."""

from dataclasses import dataclass

from imladris.server.audit import Record
from imladris.server.features.citations.models import ClaimType
from imladris.server.features.events.models import ClockSkew, Event
from imladris.server.features.findings.models import Finding
from imladris.server.features.findings.schemas import Kind as NodeKind
from imladris.server.features.imports.models import RecordType
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.reference_data.models import ReferenceLink
from imladris.server.features.review.models import ReviewKind
from imladris.server.features.verdicts.models import Verdict


@dataclass(frozen=True)
class RecordKind:
    model: type[Record]
    claim_type: ClaimType
    review_kind: ReviewKind
    node_kind: NodeKind


KINDS: dict[RecordType, RecordKind] = {
    RecordType.OBSERVATION: RecordKind(
        Observation, ClaimType.OBSERVATION, ReviewKind.OBSERVATION, "observation"
    ),
    RecordType.RELATIONSHIP: RecordKind(
        Relationship, ClaimType.RELATIONSHIP, ReviewKind.RELATIONSHIP, "relationship"
    ),
    RecordType.EVENT: RecordKind(Event, ClaimType.EVENT, ReviewKind.EVENT, "event"),
    RecordType.FINDING: RecordKind(Finding, ClaimType.FINDING, ReviewKind.FINDING, "finding"),
    RecordType.VERDICT: RecordKind(Verdict, ClaimType.VERDICT, ReviewKind.VERDICT, "verdict"),
    RecordType.CLOCK_SKEW: RecordKind(
        ClockSkew, ClaimType.CLOCK_SKEW, ReviewKind.CLOCK_SKEW, "clock_skew"
    ),
    RecordType.REFERENCE_LINK: RecordKind(
        ReferenceLink, ClaimType.REFERENCE_LINK, ReviewKind.REFERENCE_LINK, "reference_link"
    ),
}
