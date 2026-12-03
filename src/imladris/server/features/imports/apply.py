"""Apply a validated bundle to an Incident inside the caller's transaction.

Records are matched by natural key first, so loading the same material twice records the second
Import's records as `matched` and creates nothing. A record that fails is reported by its bundle
id; any failure refuses the whole bundle, so an Import is all or nothing.
"""

import re
import uuid
from collections.abc import Callable
from dataclasses import dataclass
from typing import Any

import sqlalchemy as sa
from fastapi import HTTPException
from pydantic import TypeAdapter, ValidationError
from sqlalchemy.orm import Session

from imladris.server.codes import next_code
from imladris.server.features.events.api import record_event
from imladris.server.features.events.models import Event, Precision
from imladris.server.features.events.schemas import EventIn
from imladris.server.features.findings.api import cite_target, record_finding
from imladris.server.features.findings.models import Finding
from imladris.server.features.findings.schemas import FindingCitationIn, FindingIn
from imladris.server.features.imports.bundle import (
    BundleIn,
    EventRecord,
    FindingRecord,
    ObservationRecord,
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
from imladris.server.features.observations.api import record_observation, record_relationship
from imladris.server.features.observations.lookup import find_observation, live_observations
from imladris.server.features.observations.models import Kind, Observation, Relationship
from imladris.server.features.observations.schemas import ObservationIn, RelationshipIn
from imladris.server.features.verdicts.api import record_verdict
from imladris.server.features.verdicts.models import Verdict
from imladris.server.features.verdicts.schemas import VerdictIn

_CODE = re.compile(r"^[A-Z]{2,3}-\d+$")
_OBSERVATIONS = TypeAdapter(ObservationIn)
_REFERENCES = ("host", "target")
_LOOSE_KINDS = {Kind.HOST, Kind.DOMAIN_NAME, Kind.USER_ACCOUNT, Kind.IDENTITY, Kind.THREAT_ACTOR}


def _loose(kind: str, name: str) -> str:
    """Hosts are the same machine with or without a domain suffix."""
    folded = name.strip().lower()
    return folded.split(".")[0] if kind == Kind.HOST else folded


@dataclass(frozen=True)
class Resolved:
    type: RecordType
    code: str
    id: uuid.UUID


class RecordError(Exception):
    pass


class Applier:
    def __init__(self, session: Session, incident: Incident, bundle: BundleIn) -> None:
        self.session = session
        self.incident = incident
        self.bundle = bundle
        self.batch: ImportBatch
        self.done: dict[str, Resolved] = {}
        self.local = {r.id: r for r in bundle.records}
        self.problems: list[str] = []
        self.failed: set[str] = set()
        self.outcomes: dict[str, Outcome] = {}

    def run(self, batch: ImportBatch) -> None:
        self.batch = batch
        records = self.bundle.records
        ids = [r.id for r in records]
        for dup in sorted({i for i in ids if ids.count(i) > 1}):
            self.problems.append(f"record {dup}: the id is used more than once")
        if self.problems:
            raise HTTPException(422, self.problems)
        for observation in self._observation_order():
            self._step(observation, self._observation)
        for record in records:
            if isinstance(record, RelationshipRecord):
                self._step(record, self._relationship)
            elif isinstance(record, EventRecord):
                self._step(record, self._event)
            elif isinstance(record, VerdictRecord):
                self._step(record, self._verdict)
        findings = [r for r in records if isinstance(r, FindingRecord)]
        for finding in findings:
            self._step(finding, self._finding)
        for finding in findings:
            self._step(finding, self._finding_citations)
        if self.problems:
            raise HTTPException(422, self.problems)

    def _step(self, record: Any, action: Callable[[Any], None]) -> None:
        if record.id in self.failed:
            return
        try:
            with self.session.begin_nested():
                action(record)
        except HTTPException as exc:
            self._fail(record.id, exc.detail)
        except ValidationError as exc:
            for err in exc.errors(include_url=False, include_context=False):
                where = ".".join(str(p) for p in err["loc"])
                self._fail(record.id, f"{where}: {err['msg']}" if where else err["msg"])
        except RecordError as exc:
            self._fail(record.id, str(exc))

    def _fail(self, record_id: str, message: Any) -> None:
        self.failed.add(record_id)
        text = message if isinstance(message, str) else "; ".join(str(m) for m in message)
        self.problems.append(f"record {record_id}: {text}")

    def _ref(self, value: str, *allowed: RecordType) -> str:
        """A bundle id becomes the code of the record it names; a code passes through."""
        if value in self.local:
            if value in self.failed:
                raise RecordError(f"refers to {value}, which failed")
            found = self.done.get(value)
            if found is None:
                raise RecordError(f"refers to {value}, which is not available yet")
            if found.type not in allowed:
                raise RecordError(f"{value} is a {found.type}, not a {' or '.join(allowed)}")
            return found.code
        if _CODE.match(value):
            return value
        raise RecordError(f"{value} is neither a record in this bundle nor a record code")

    def _observation_order(self) -> list[ObservationRecord]:
        observations = {r.id: r for r in self.bundle.records if isinstance(r, ObservationRecord)}
        ordered: list[ObservationRecord] = []
        state: dict[str, int] = {}

        def visit(record: ObservationRecord) -> None:
            if state.get(record.id) == 2:
                return
            if state.get(record.id) == 1:
                self.problems.append(f"record {record.id}: references form a cycle")
                return
            state[record.id] = 1
            for key in _REFERENCES:
                dep = record.data.get(key)
                if isinstance(dep, str) and dep in observations:
                    visit(observations[dep])
            state[record.id] = 2
            ordered.append(record)

        for record in observations.values():
            visit(record)
        return ordered

    def _note(
        self,
        local_id: str,
        type_: RecordType,
        record_id: uuid.UUID,
        code: str,
        outcome: Outcome,
        warnings: list[str] | None = None,
    ) -> None:
        self.done[local_id] = Resolved(type_, code, record_id)
        self.outcomes[local_id] = outcome
        self.session.add(
            ImportRecord(
                incident_id=self.incident.id,
                import_id=self.batch.id,
                record_type=type_,
                record_id=record_id,
                code=code,
                local_id=local_id,
                outcome=outcome,
                warnings=warnings or [],
            )
        )

    def _observation(self, record: ObservationRecord) -> None:
        data = dict(record.data)
        for key in _REFERENCES:
            if isinstance(data.get(key), str):
                data[key] = self._ref(data[key], RecordType.OBSERVATION)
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
            self._note(record.id, RecordType.OBSERVATION, found.id, found.code, Outcome.MATCHED)
            return
        created = record_observation(self.session, self.incident, body)
        twin = self._likely_duplicate(created)
        self._note(
            record.id,
            RecordType.OBSERVATION,
            created.id,
            created.code,
            Outcome.CREATED,
            [f"{DUPLICATE_PREFIX}{twin}"] if twin else [],
        )

    def _likely_duplicate(self, new: Observation) -> str | None:
        """Another live Observation of the same kind that names the same thing, so Merge may fit."""
        if new.kind not in _LOOSE_KINDS:
            return None
        wanted = _loose(new.kind, new.name)
        for other in self.session.scalars(
            sa.select(Observation)
            .where(
                *live_observations(self.incident),
                Observation.kind == new.kind,
                Observation.id != new.id,
            )
            .order_by(Observation.code)
        ):
            if _loose(other.kind, other.name) == wanted:
                return other.code
        return None

    def _observation_id(self, code: str) -> uuid.UUID:
        return find_observation(self.session, self.incident, code).id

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
                record.id, RecordType.RELATIONSHIP, existing.id, existing.code, Outcome.MATCHED
            )
            return
        created = record_relationship(self.session, self.incident, body)
        self._note(record.id, RecordType.RELATIONSHIP, created.id, created.code, Outcome.CREATED)

    def _event(self, record: EventRecord) -> None:
        body = EventIn(
            **record.model_dump(exclude={"type", "id", "observations"}),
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
            self._note(record.id, RecordType.EVENT, existing.id, existing.code, Outcome.MATCHED)
            return
        created = record_event(self.session, self.incident, body)
        created.import_code = self.batch.code
        warnings = [f"{body.precision} precision"] if body.precision is not Precision.SECOND else []
        self._note(record.id, RecordType.EVENT, created.id, created.code, Outcome.CREATED, warnings)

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
            self._note(record.id, RecordType.VERDICT, existing.id, existing.code, Outcome.MATCHED)
            return
        body = VerdictIn(
            verdict=record.verdict, confidence=record.confidence, citations=record.citations
        )
        created = record_verdict(self.session, self.incident, code, body)
        self._note(record.id, RecordType.VERDICT, created.id, created.code, Outcome.CREATED)

    def _finding(self, record: FindingRecord) -> None:
        wanted = " ".join(record.statement.lower().split())
        existing = next(
            (
                f
                for f in self.session.scalars(
                    sa.select(Finding).where(
                        Finding.incident_id == self.incident.id, Finding.deleted_at.is_(None)
                    )
                )
                if " ".join(f.statement.lower().split()) == wanted
            ),
            None,
        )
        if existing is not None:
            self._note(record.id, RecordType.FINDING, existing.id, existing.code, Outcome.MATCHED)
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
        self._note(record.id, RecordType.FINDING, created.id, created.code, Outcome.CREATED)

    def _finding_citations(self, record: FindingRecord) -> None:
        made = self.done.get(record.id)
        if made is None or self.outcomes[record.id] is not Outcome.CREATED:
            return
        finding = self.session.get_one(Finding, made.id)
        for cite in record.citations:
            target = self._ref(
                cite.target,
                RecordType.RELATIONSHIP,
                RecordType.EVENT,
                RecordType.FINDING,
            )
            cite_target(
                self.session,
                self.incident,
                finding,
                FindingCitationIn(
                    target=target,
                    stance=cite.stance,
                    locator=cite.locator,
                    excerpt=cite.excerpt,
                ),
            )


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
