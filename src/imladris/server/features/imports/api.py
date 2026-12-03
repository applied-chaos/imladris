import hashlib
from dataclasses import dataclass
from typing import Annotated, Any

import sqlalchemy as sa
from fastapi import APIRouter, Depends, HTTPException, Path, Query, Request, Response, status
from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.auth import CurrentPrincipal, DbSession
from imladris.server.codes import CODE_PATTERN
from imladris.server.features.evidence.access import hidden_from
from imladris.server.features.findings.schemas import SupportState
from imladris.server.features.findings.support import Graph, evaluate_claim, load_graph
from imladris.server.features.imports import rollback
from imladris.server.features.imports.apply import Applier, new_batch
from imladris.server.features.imports.bundle import BundleError, BundleIn, parse_bundle
from imladris.server.features.imports.models import ImportBatch, ImportRecord, Outcome, RecordType
from imladris.server.features.imports.schemas import (
    AcceptResult,
    AcceptSkipped,
    ImportCode,
    ImportDetail,
    ImportRecordOut,
    ImportRecordsOut,
    ImportResult,
    ImportSummary,
    RollbackIn,
    RollbackPreview,
)
from imladris.server.features.imports.service import (
    ORDER,
    as_summary,
    describe,
    needs_support,
    node_key,
    record_out,
    records_of,
    review_kind,
    review_states,
    summaries,
    tombstoned,
)
from imladris.server.features.incidents.access import (
    AsAnalyst,
    AsImporter,
    AsViewer,
    IncidentAccess,
)
from imladris.server.features.incidents.models import Role
from imladris.server.features.review import service as review_service
from imladris.server.features.review.api import AsReviewer
from imladris.server.features.review.models import ReviewState

router = APIRouter(tags=["imports"])

MAX_BUNDLE_BYTES = 50 * 1024 * 1024
_BUNDLE_BODY: dict[str, Any] = {
    "requestBody": {
        "required": True,
        "description": "An Import Bundle: JSON, or NDJSON (header on the first line, one record "
        "per line). See GET /api/import-bundle/schema.",
        "content": {
            "application/json": {"schema": {"type": "object"}},
            "application/x-ndjson": {"schema": {"type": "string"}},
        },
    }
}


@dataclass(frozen=True)
class RawBody:
    data: bytes
    content_type: str | None


async def raw_body(request: Request) -> RawBody:
    declared = request.headers.get("content-length")
    if declared and declared.isdigit() and int(declared) > MAX_BUNDLE_BYTES:
        raise HTTPException(
            status.HTTP_413_CONTENT_TOO_LARGE,
            "The bundle is larger than 50 MiB; split it into several",
        )
    data = await request.body()
    if len(data) > MAX_BUNDLE_BYTES:
        raise HTTPException(
            status.HTTP_413_CONTENT_TOO_LARGE,
            "The bundle is larger than 50 MiB; split it into several",
        )
    return RawBody(data, request.headers.get("content-type"))


def _find(session: Session, access: IncidentAccess, code: str) -> ImportBatch:
    found = session.scalar(
        sa.select(ImportBatch).where(
            ImportBatch.incident_id == access.incident.id,
            ImportBatch.code == code,
            ImportBatch.deleted_at.is_(None),
        )
    )
    if found is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Import not found")
    return found


def _detail(session: Session, batch: ImportBatch) -> ImportDetail:
    return summaries(session, [batch])[0]


@router.get("/import-bundle/schema")
def bundle_schema(_principal: CurrentPrincipal) -> dict[str, Any]:
    """The JSON Schema of the current Import Bundle, for parsers and agents to validate against."""
    return BundleIn.model_json_schema()


@router.post(
    "/incidents/{incident_code}/imports",
    status_code=201,
    openapi_extra=_BUNDLE_BODY,
    responses={200: {"model": ImportResult, "description": "This exact bundle is already loaded"}},
)
def create_import(
    access: AsImporter,
    session: DbSession,
    payload: Annotated[RawBody, Depends(raw_body)],
    response: Response,
) -> ImportResult:
    """Load an Import Bundle as one Import, all or nothing. Records are matched by natural key,
    so sending the same material again changes nothing. An Agent's claims land `proposed`; its
    token needs the `import` scope."""
    incident = access.incident
    sha256 = hashlib.sha256(payload.data).hexdigest()
    existing = session.scalar(
        sa.select(ImportBatch).where(
            ImportBatch.incident_id == incident.id,
            ImportBatch.bundle_sha256 == sha256,
            ImportBatch.rolled_back_at.is_(None),
            ImportBatch.deleted_at.is_(None),
        )
    )
    if existing is not None:
        response.status_code = 200
        return ImportResult(batch=_detail(session, existing), already_imported=True)
    try:
        bundle = parse_bundle(payload.data, payload.content_type)
    except BundleError as exc:
        raise HTTPException(status.HTTP_422_UNPROCESSABLE_CONTENT, exc.problems) from exc
    if not bundle.records:
        raise HTTPException(status.HTTP_422_UNPROCESSABLE_CONTENT, ["The bundle has no records"])
    batch = new_batch(session, incident, bundle, sha256)
    Applier(session, incident, bundle, batch, access.principal).run()
    session.commit()
    return ImportResult(batch=_detail(session, batch), already_imported=False)


@router.get("/incidents/{incident_code}/imports")
def list_imports(access: AsViewer, session: DbSession) -> list[ImportSummary]:
    """Imports into the Incident, newest first."""
    batches = list(
        session.scalars(
            sa.select(ImportBatch)
            .where(ImportBatch.incident_id == access.incident.id, ImportBatch.deleted_at.is_(None))
            .order_by(ImportBatch.created_at.desc(), ImportBatch.code.desc())
        )
    )
    return [as_summary(d) for d in summaries(session, batches)]


@router.get("/incidents/{incident_code}/imports/{code}")
def get_import(
    code: Annotated[ImportCode, Path()], access: AsViewer, session: DbSession
) -> ImportDetail:
    """An Import: Author, source, bundle hash, counts by record type and validation warnings."""
    return _detail(session, _find(session, access, code))


@router.get("/incidents/{incident_code}/imports/{code}/records")
def list_import_records(
    code: Annotated[ImportCode, Path()],
    access: AsViewer,
    session: DbSession,
    type: Annotated[RecordType | None, Query()] = None,
    review_state: Annotated[ReviewState | None, Query()] = None,
    warnings_only: bool = False,
    warning: Annotated[str | None, Query(description="Only records with this warning")] = None,
    limit: Annotated[int, Query(ge=1, le=500)] = 100,
    offset: Annotated[int, Query(ge=0)] = 0,
) -> ImportRecordsOut:
    """The records an Import created or matched, tombstoned ones included."""
    batch = _find(session, access, code)
    rows = records_of(session, [batch.id])
    states = review_states(session, rows)
    gone = tombstoned(session, rows)
    picked = [
        r
        for r in rows
        if (type is None or r.record_type is type)
        and (review_state is None or states[r.record_id] is review_state)
        and (not warnings_only or r.warnings)
        and (warning is None or warning in r.warnings)
    ]
    page = picked[offset : offset + limit]
    text = describe(session, page)
    return ImportRecordsOut(
        total=len(picked), items=[record_out(r, text, states, gone) for r in page]
    )


@router.get("/incidents/{incident_code}/imports/{code}/rollback-preview")
def preview_rollback(
    code: Annotated[ImportCode, Path()], access: AsViewer, session: DbSession
) -> RollbackPreview:
    """What a rollback would tombstone, and the claims by others that depend on it."""
    batch = _find(session, access, code)
    rows = records_of(session, [batch.id])
    made = rollback.created(rows)
    counts = {t: n for t in ORDER if (n := sum(1 for r in made if r.record_type is t))}
    return RollbackPreview(
        code=batch.code,
        counts=counts,
        total=len(made),
        dependents=rollback.dependents(session, access.incident, rows),
    )


@router.post("/incidents/{incident_code}/imports/{code}/rollback")
def roll_back(
    code: Annotated[ImportCode, Path()], body: RollbackIn, access: AsAnalyst, session: DbSession
) -> ImportDetail:
    """Tombstone every record the Import created, in one step. Nothing is deleted; each record
    can be restored on its own. A Lead, or the human who made the Import, may do this."""
    batch = _find(session, access, code)
    if access.role is not Role.LEAD and batch.created_by != access.principal.id:
        raise HTTPException(
            status.HTTP_403_FORBIDDEN, "Only a Lead or the Import's own Author can roll it back"
        )
    if batch.rolled_back_at is not None:
        raise HTTPException(status.HTTP_409_CONFLICT, f"{batch.code} is already rolled back")
    if body.confirm.strip() != batch.code:
        raise HTTPException(status.HTTP_422_UNPROCESSABLE_CONTENT, f"Type {batch.code} to confirm")
    rollback.start(session, access.incident, batch, access.principal, utcnow())
    session.commit()
    return _detail(session, batch)


@router.post("/incidents/{incident_code}/imports/{code}/records/{record_code}/restore")
def restore_record(
    code: Annotated[ImportCode, Path()],
    record_code: Annotated[str, Path(pattern=CODE_PATTERN)],
    access: AsAnalyst,
    session: DbSession,
) -> ImportRecordOut:
    """Bring one rolled-back record back, with its Citations and links."""
    batch = _find(session, access, code)
    row = session.scalar(
        sa.select(ImportRecord).where(
            ImportRecord.import_id == batch.id,
            ImportRecord.code == record_code,
            ImportRecord.outcome == Outcome.CREATED,
        )
    )
    if row is None or batch.rolled_back_at is None:
        raise HTTPException(
            status.HTTP_404_NOT_FOUND, "Rolled-back record not found in this Import"
        )
    rollback.restore(session, access.incident, batch.rolled_back_at, row)
    session.commit()
    rows = [row]
    return record_out(
        row, describe(session, rows), review_states(session, rows), tombstoned(session, rows)
    )


def _supported(graph: Graph, row: ImportRecord) -> bool:
    return evaluate_claim(graph, node_key(row)).state is SupportState.SUPPORTED


@router.post("/incidents/{incident_code}/imports/{code}/accept")
def accept_valid(
    code: Annotated[ImportCode, Path()], access: AsReviewer, session: DbSession
) -> AcceptResult:
    """Accept every proposed claim the Import created that is Supported; leave the rest."""
    batch = _find(session, access, code)
    rows = records_of(session, [batch.id])
    gone = tombstoned(session, rows)
    states = review_states(session, rows)
    pending = [
        r
        for r in rollback.created(rows)
        if states.get(r.record_id) is ReviewState.PROPOSED and r.record_id not in gone
    ]
    accepted: list[str] = []
    for _ in range(len(pending) + 1):
        graph = load_graph(session, access.incident, hidden_from(session, access))
        progress = False
        for r in list(pending):
            if not needs_support(r) or _supported(graph, r):
                review_service.set_state(
                    session,
                    access.incident,
                    review_kind(r),
                    r.record_id,
                    ReviewState.ACCEPTED,
                    access.principal,
                    "",
                )
                session.flush()
                pending.remove(r)
                accepted.append(r.code)
                progress = True
        if not progress or not pending:
            break
    session.commit()
    graph = load_graph(session, access.incident, hidden_from(session, access))
    skipped = []
    for r in pending:
        support = evaluate_claim(graph, node_key(r))
        why = support.problems[0].detail if support.problems else support.state.value
        skipped.append(AcceptSkipped(code=r.code, reason=why))
    return AcceptResult(accepted=accepted, skipped=skipped)
