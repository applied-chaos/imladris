"""Apply a validated bundle to an Incident inside the caller's transaction. Records match by
natural key first, and any failed record refuses the whole bundle."""

import uuid
from collections.abc import Callable
from dataclasses import dataclass

import sqlalchemy as sa
from fastapi import HTTPException, status
from pydantic import TypeAdapter, ValidationError
from sqlalchemy.orm import Session

from imladris.server.auth import Principal, PrincipalKind
from imladris.server.codes import RecordCode, as_record_code, next_code
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.citations.service import add_citation, find_evidence
from imladris.server.features.events.models import ClockSkew, Event, Precision
from imladris.server.features.events.schemas import EventIn, SkewIn
from imladris.server.features.events.service import record_clock_skew, record_event
from imladris.server.features.evidence.models import Evidence
from imladris.server.features.findings.models import Finding, FindingLink, LinkTarget, statement_key
from imladris.server.features.findings.schemas import FindingCitationIn, FindingIn
from imladris.server.features.findings.service import cite_target, record_finding
from imladris.server.features.imports.bundle import (
    BundleId,
    BundleIn,
    ClockSkewRecord,
    EventRecord,
    FindingRecord,
    ObservationRecord,
    RecordIn,
    ReferenceLinkRecord,
    RelationshipRecord,
    VerdictRecord,
)
from imladris.server.features.imports.models import (
    DUPLICATE_PREFIX,
    ImportBatch,
    ImportRecord,
    Outcome,
    RecordType,
)
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import find_observation, live_observations
from imladris.server.features.observations.models import Kind, Observation, Relationship
from imladris.server.features.observations.schemas import ObservationIn, RelationshipIn
from imladris.server.features.observations.service import record_observation, record_relationship
from imladris.server.features.reference_data import sources
from imladris.server.features.reference_data.links import add_link
from imladris.server.features.reference_data.models import ReferenceLink
from imladris.server.features.reference_data.service import find_item
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState
from imladris.server.features.review.service import set_state
from imladris.server.features.verdicts.models import Verdict
from imladris.server.features.verdicts.schemas import VerdictIn
from imladris.server.features.verdicts.service import record_verdict

_OBSERVATIONS = TypeAdapter(ObservationIn)
_FUZZY_KINDS = {Kind.HOST, Kind.DOMAIN_NAME, Kind.USER_ACCOUNT, Kind.IDENTITY, Kind.THREAT_ACTOR}
CitationKey = tuple[str, str, str, str]
_IMPORTED_REJECTION = "Rejected in the Incident this bundle was exported from"


def fuzzy_key(kind: Kind, name: str) -> str:
    """Hosts are the same machine with or without a domain suffix."""
    folded = name.strip().lower()
    return folded.split(".")[0] if kind is Kind.HOST else folded


@dataclass(frozen=True)
class Resolved:
    kind: RecordType
    code: RecordCode
    id: uuid.UUID


class RecordError(Exception):
    """A record the bundle names cannot be applied; the message says why."""


class Applier:
    def __init__(
        self,
        session: Session,
        incident: Incident,
        bundle: BundleIn,
        batch: ImportBatch,
        principal: Principal,
    ) -> None:
        self.session = session
        self.incident = incident
        self.bundle = bundle
        self.batch = batch
        self.principal = principal
        self.resolved: dict[BundleId, Resolved] = {}
        self.bundle_records: dict[BundleId, RecordIn] = {r.id: r for r in bundle.records}
        self.problems: list[str] = []
        self.failed: set[BundleId] = set()
        self.import_records: dict[BundleId, ImportRecord] = {}

    def run(self) -> None:
        ids = [r.id for r in self.bundle.records]
        for dup in sorted({i for i in ids if ids.count(i) > 1}):
            self.problems.append(f"record {dup}: the id is used more than once")
        if self.problems:
            raise HTTPException(status.HTTP_422_UNPROCESSABLE_CONTENT, self.problems)
        for observation in self._observation_order():
            self._attempt(observation, self._observation)
        for skew in self._of(ClockSkewRecord):
            self._attempt(skew, self._clock_skew)
        for record in self.bundle.records:
            match record:
                case RelationshipRecord():
                    self._attempt(record, self._relationship)
                case EventRecord():
                    self._attempt(record, self._event)
                case VerdictRecord():
                    self._attempt(record, self._verdict)
                case (
                    ObservationRecord()
                    | ClockSkewRecord()
                    | FindingRecord()
                    | ReferenceLinkRecord()
                ):
                    continue
        findings = self._of(FindingRecord)
        for finding in findings:
            self._attempt(finding, self._finding)
        for link in self._of(ReferenceLinkRecord):
            self._attempt(link, self._reference_link)
        for finding in findings:
            self._attempt(finding, self._finding_citations)
        if self.problems:
            raise HTTPException(status.HTTP_422_UNPROCESSABLE_CONTENT, self.problems)

    def _of[R: RecordIn](self, kind: type[R]) -> list[R]:
        return [r for r in self.bundle.records if isinstance(r, kind)]

    def _attempt[R: RecordIn](self, record: R, action: Callable[[R], None]) -> None:
        if record.id in self.failed:
            return
        try:
            with self.session.begin_nested():
                action(record)
        except HTTPException as exc:
            detail = exc.detail
            self._fail(record.id, detail if isinstance(detail, str) else str(detail))
        except ValidationError as exc:
            for err in exc.errors(include_url=False, include_context=False):
                where = ".".join(str(p) for p in err["loc"])
                self._fail(record.id, f"{where}: {err['msg']}" if where else err["msg"])
        except RecordError as exc:
            self._fail(record.id, str(exc))

    def _fail(self, record_id: BundleId, message: str) -> None:
        self.failed.add(record_id)
        self.problems.append(f"record {record_id}: {message}")

    def _ref(self, value: str, *allowed: RecordType) -> RecordCode:
        """A bundle id becomes the code of the record it names; a code passes through."""
        bundle_id = BundleId(value)
        if bundle_id in self.bundle_records:
            if bundle_id in self.failed:
                raise RecordError(f"refers to {value}, which failed")
            found = self.resolved.get(bundle_id)
            if found is None:
                raise RecordError(f"refers to {value}, which is not available yet")
            if found.kind not in allowed:
                raise RecordError(f"{value} is a {found.kind}, not a {' or '.join(allowed)}")
            return found.code
        code = as_record_code(value)
        if code is None:
            raise RecordError(f"{value} is neither a record in this bundle nor a record code")
        return code

    def _observation_order(self) -> list[ObservationRecord]:
        observations = {r.id: r for r in self._of(ObservationRecord)}
        ordered: list[ObservationRecord] = []
        state: dict[BundleId, int] = {}

        def visit(record: ObservationRecord) -> None:
            if state.get(record.id) == 2:
                return
            if state.get(record.id) == 1:
                self.problems.append(f"record {record.id}: references form a cycle")
                return
            state[record.id] = 1
            for dep in record.references().values():
                if (needed := observations.get(BundleId(dep))) is not None:
                    visit(needed)
            state[record.id] = 2
            ordered.append(record)

        for record in observations.values():
            visit(record)
        return ordered

    def _note(
        self,
        local_id: BundleId,
        kind: RecordType,
        record_id: uuid.UUID,
        code: RecordCode,
        outcome: Outcome,
        warnings: list[str] | None = None,
    ) -> None:
        self.resolved[local_id] = Resolved(kind, code, record_id)
        row = ImportRecord(
            incident_id=self.incident.id,
            import_id=self.batch.id,
            record_type=kind,
            record_id=record_id,
            code=code,
            local_id=local_id,
            outcome=outcome,
            warnings=warnings or [],
        )
        self.import_records[local_id] = row
        self.session.add(row)

    def _review(self, state: ReviewState, kind: ReviewKind, record_id: uuid.UUID) -> None:
        """Honour the Review State a human Import carries; an Agent's claims stay proposed."""
        if state is ReviewState.ACCEPTED or self.principal.kind is not PrincipalKind.HUMAN:
            return
        if state is ReviewState.PROPOSED:
            self.session.add(
                ClaimReview(
                    incident_id=self.incident.id,
                    claim_kind=kind,
                    claim_id=record_id,
                    state=ReviewState.PROPOSED,
                )
            )
            return
        set_state(
            self.session, self.incident, kind, record_id, state, self.principal, _IMPORTED_REJECTION
        )

    def _import_code(self, prefix: str) -> RecordCode:
        code = as_record_code(next_code(self.session, prefix, incident_id=self.incident.id))
        if code is None:
            raise RecordError(f"{prefix} did not yield a record code")
        return code

    def _observation(self, record: ObservationRecord) -> None:
        data = dict(record.data)
        for key, value in record.references().items():
            data[key] = self._ref(value, RecordType.OBSERVATION)
        body = _OBSERVATIONS.validate_python(data)
        found = self.session.scalars(
            sa.select(Observation)
            .where(
                Observation.incident_id == self.incident.id,
                Observation.deleted_at.is_(None),
                Observation.kind == body.kind,
                Observation.natural_key == body.natural_key(),
            )
            .order_by(Observation.merged_into_id.is_(None).desc())
        ).first()
        while found is not None and found.merged_into_id is not None:
            found = self.session.get(Observation, found.merged_into_id)
        if found is not None:
            self._note(
                record.id,
                RecordType.OBSERVATION,
                found.id,
                RecordCode(found.code),
                Outcome.MATCHED,
            )
            return
        created = record_observation(self.session, self.incident, body)
        for cite in record.citations:
            add_citation(self.session, self.incident, ClaimType.OBSERVATION, created.id, cite)
        twin = self._likely_duplicate(created)
        self._note(
            record.id,
            RecordType.OBSERVATION,
            created.id,
            RecordCode(created.code),
            Outcome.CREATED,
            [f"{DUPLICATE_PREFIX}{twin}"] if twin else [],
        )

    def _likely_duplicate(self, new: Observation) -> str | None:
        """Another live Observation of the same kind that names the same thing, so Merge may fit."""
        kind = Kind(new.kind)
        if kind not in _FUZZY_KINDS:
            return None
        wanted = fuzzy_key(kind, new.name)
        for other in self.session.scalars(
            sa.select(Observation)
            .where(
                *live_observations(self.incident),
                Observation.kind == new.kind,
                Observation.id != new.id,
            )
            .order_by(Observation.code)
        ):
            if fuzzy_key(kind, other.name) == wanted:
                return other.code
        return None

    def _observation_id(self, code: str) -> uuid.UUID:
        return find_observation(self.session, self.incident, code).id

    def _clock_skew(self, record: ClockSkewRecord) -> None:
        host_code = self._ref(record.host, RecordType.OBSERVATION)
        host = find_observation(self.session, self.incident, host_code)
        if host.kind != Kind.HOST:
            raise RecordError(f"{host_code} is not a Host")
        current = self.session.scalars(
            sa.select(ClockSkew).where(ClockSkew.host_id == host.id, ClockSkew.deleted_at.is_(None))
        ).first()
        code = self._import_code("CS")
        if current is not None:
            if current.offset_seconds != record.offset_seconds:
                raise RecordError(
                    f"{host_code} already has a Clock Skew of {current.offset_seconds} s; "
                    "clear it first"
                )
            self._note(record.id, RecordType.CLOCK_SKEW, current.id, code, Outcome.MATCHED)
            return
        created = record_clock_skew(
            self.session,
            self.incident,
            host.id,
            SkewIn(
                offset_seconds=record.offset_seconds, note=record.note, citations=record.citations
            ),
        )
        self._note(record.id, RecordType.CLOCK_SKEW, created.id, code, Outcome.CREATED)

    def _relationship(self, record: RelationshipRecord) -> None:
        source = self._ref(record.source, RecordType.OBSERVATION)
        target = self._ref(record.target, RecordType.OBSERVATION)
        body = RelationshipIn(
            type=record.relationship_type,
            source=source,
            target=target,
            start_time=record.start_time,
            stop_time=record.stop_time,
            confidence=record.confidence,
            description=record.description,
            citations=record.citations,
        )
        existing = self.session.scalar(
            sa.select(Relationship).where(
                Relationship.incident_id == self.incident.id,
                Relationship.deleted_at.is_(None),
                Relationship.type == body.type,
                Relationship.source_id == self._observation_id(source),
                Relationship.target_id == self._observation_id(target),
                Relationship.start_time.is_not_distinct_from(body.start_time),
                Relationship.stop_time.is_not_distinct_from(body.stop_time),
            )
        )
        if existing is not None:
            self._note(
                record.id,
                RecordType.RELATIONSHIP,
                existing.id,
                RecordCode(existing.code),
                Outcome.MATCHED,
            )
            return
        created = record_relationship(self.session, self.incident, body)
        self._review(record.review_state, ReviewKind.RELATIONSHIP, created.id)
        self._note(
            record.id,
            RecordType.RELATIONSHIP,
            created.id,
            RecordCode(created.code),
            Outcome.CREATED,
        )

    def _event(self, record: EventRecord) -> None:
        body = EventIn(
            **record.model_dump(exclude={"type", "id", "observations", "review_state"}),
            observations=[self._ref(o, RecordType.OBSERVATION) for o in record.observations],
        )
        existing = self.session.scalar(
            sa.select(Event).where(
                Event.incident_id == self.incident.id,
                Event.deleted_at.is_(None),
                Event.description == body.description,
                Event.starts_at == body.time,
                Event.kind == body.kind,
                Event.precision == body.precision,
                Event.ends_at.is_not_distinct_from(body.end_time),
            )
        )
        if existing is not None:
            self._note(
                record.id, RecordType.EVENT, existing.id, RecordCode(existing.code), Outcome.MATCHED
            )
            return
        created = record_event(self.session, self.incident, body)
        created.import_code = self.batch.code
        self._review(record.review_state, ReviewKind.EVENT, created.id)
        warnings = [f"{body.precision} precision"] if body.precision is not Precision.SECOND else []
        self._note(
            record.id,
            RecordType.EVENT,
            created.id,
            RecordCode(created.code),
            Outcome.CREATED,
            warnings,
        )

    def _verdict(self, record: VerdictRecord) -> None:
        code = self._ref(record.observation, RecordType.OBSERVATION)
        existing = self.session.scalar(
            sa.select(Verdict).where(
                Verdict.incident_id == self.incident.id,
                Verdict.deleted_at.is_(None),
                Verdict.observation_id == self._observation_id(code),
                Verdict.verdict == record.verdict,
            )
        )
        if existing is not None:
            self._note(
                record.id,
                RecordType.VERDICT,
                existing.id,
                RecordCode(existing.code),
                Outcome.MATCHED,
            )
            return
        body = VerdictIn(
            verdict=record.verdict, confidence=record.confidence, citations=record.citations
        )
        created = record_verdict(self.session, self.incident, code, body)
        self._review(record.review_state, ReviewKind.VERDICT, created.id)
        self._note(
            record.id, RecordType.VERDICT, created.id, RecordCode(created.code), Outcome.CREATED
        )

    def _reference_link(self, record: ReferenceLinkRecord) -> None:
        source = sources.resolve(
            self.session,
            self.incident,
            self._ref(
                record.source,
                RecordType.OBSERVATION,
                RecordType.EVENT,
                RecordType.FINDING,
            ),
        )
        try:
            item = find_item(self.session, record.reference)
        except HTTPException:
            raise RecordError(f"{record.reference} is not in Reference Data") from None
        existing = self.session.scalar(
            sa.select(ReferenceLink).where(
                ReferenceLink.incident_id == self.incident.id,
                ReferenceLink.deleted_at.is_(None),
                ReferenceLink.type == record.link_type,
                ReferenceLink.source_type == source.type,
                ReferenceLink.source_id == source.id,
                ReferenceLink.reference_id == item.id,
            )
        )
        if existing is not None:
            self._note(
                record.id,
                RecordType.REFERENCE_LINK,
                existing.id,
                RecordCode(existing.code),
                Outcome.MATCHED,
            )
            return
        created = add_link(
            self.session,
            self.incident,
            source,
            record.link_type,
            item,
            confidence=record.confidence,
            description=record.description,
        )
        for cite in record.citations:
            add_citation(self.session, self.incident, ClaimType.REFERENCE_LINK, created.id, cite)
        self._review(record.review_state, ReviewKind.REFERENCE_LINK, created.id)
        self._note(
            record.id,
            RecordType.REFERENCE_LINK,
            created.id,
            RecordCode(created.code),
            Outcome.CREATED,
        )

    def _finding(self, record: FindingRecord) -> None:
        wanted = statement_key(record.statement)
        existing = next(
            (
                f
                for f in self.session.scalars(
                    sa.select(Finding).where(
                        Finding.incident_id == self.incident.id, Finding.deleted_at.is_(None)
                    )
                )
                if f.statement_key() == wanted
            ),
            None,
        )
        if existing is not None:
            self._note(
                record.id,
                RecordType.FINDING,
                existing.id,
                RecordCode(existing.code),
                Outcome.MATCHED,
            )
            return
        created = record_finding(
            self.session,
            self.incident,
            FindingIn(
                statement=record.statement,
                narrative=record.narrative,
                confidence=record.confidence,
            ),
        )
        self._review(record.review_state, ReviewKind.FINDING, created.id)
        self._note(
            record.id, RecordType.FINDING, created.id, RecordCode(created.code), Outcome.CREATED
        )

    def _finding_citations(self, record: FindingRecord) -> None:
        made = self.resolved.get(record.id)
        if made is None:
            return
        row = self.import_records[record.id]
        finding = self.session.get_one(Finding, made.id)
        have = self._cited(finding) if row.outcome is Outcome.MATCHED else set()
        for cite in record.citations:
            target = self._ref(
                cite.target, RecordType.RELATIONSHIP, RecordType.EVENT, RecordType.FINDING
            )
            body = FindingCitationIn(
                target=target,
                sha256=cite.sha256,
                stance=cite.stance,
                locator=cite.locator,
                excerpt=cite.excerpt,
            )
            key = self._citation_key(body)
            if key in have:
                continue
            added = cite_target(self.session, self.incident, finding, body)
            if row.outcome is Outcome.MATCHED:
                row.added = [*row.added, str(added)]
                have.add(key)

    def _citation_key(self, body: FindingCitationIn) -> CitationKey:
        """A Citation as the Finding's own ones are compared: target code, stance, locator, excerpt.
        A record target is cited once per Finding, so its locator and excerpt do not count."""
        if not body.target.startswith("EV-"):
            return (body.target, "", "", "")
        evidence = find_evidence(self.session, self.incident, body.target, body.sha256)
        code = evidence.code if evidence else body.target
        return (code, body.stance.value, body.locator, body.excerpt)

    def _cited(self, finding: Finding) -> set[CitationKey]:
        keys: set[CitationKey] = {
            (code, stance.value, locator, excerpt)
            for code, stance, locator, excerpt in self.session.execute(
                sa.select(Evidence.code, Citation.stance, Citation.locator, Citation.excerpt)
                .join(Citation, Citation.evidence_id == Evidence.id)
                .where(
                    Citation.claim_type == ClaimType.FINDING,
                    Citation.claim_id == finding.id,
                    Citation.deleted_at.is_(None),
                )
            )
        }
        for model, target_type in (
            (Relationship, LinkTarget.RELATIONSHIP),
            (Event, LinkTarget.EVENT),
            (Finding, LinkTarget.FINDING),
        ):
            keys |= {
                (code, "", "", "")
                for code in self.session.scalars(
                    sa.select(model.code)
                    .join(FindingLink, FindingLink.target_id == model.id)
                    .where(
                        FindingLink.finding_id == finding.id,
                        FindingLink.target_type == target_type,
                        FindingLink.deleted_at.is_(None),
                    )
                )
            }
        return keys


def new_batch(session: Session, incident: Incident, bundle: BundleIn, sha256: str) -> ImportBatch:
    batch = ImportBatch(
        incident_id=incident.id,
        code=next_code(session, "IM", incident_id=incident.id),
        source=bundle.source,
        bundle_version=bundle.bundle_version,
        bundle_sha256=sha256,
    )
    session.add(batch)
    session.flush()
    return batch
