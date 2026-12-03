import hashlib
import uuid
from collections.abc import Iterator
from pathlib import PurePosixPath, PureWindowsPath
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, Depends, File, Form, HTTPException, Path, Query, Request, UploadFile
from fastapi.responses import StreamingResponse
from pydantic import AwareDatetime
from sqlalchemy.orm import Session, aliased

from imladris.server.audit import utcnow
from imladris.server.auth import DbSession, Principal, PrincipalKind
from imladris.server.blobs import BlobStore, hash_stream
from imladris.server.codes import next_code
from imladris.server.features.evidence.models import (
    CustodyAction,
    CustodyEntry,
    Evidence,
    EvidenceType,
    Storage,
)
from imladris.server.features.evidence.schemas import (
    CustodyEntryOut,
    CustodyRecord,
    EvidenceCode,
    EvidenceMeta,
    EvidenceOut,
    EvidenceRegister,
    Preview,
    Verification,
)
from imladris.server.features.incidents.access import (
    AsAnalyst,
    AsViewer,
    IncidentAccess,
    active_membership,
)
from imladris.server.features.incidents.models import Incident

router = APIRouter(prefix="/incidents/{incident_code}/evidence", tags=["evidence"])

MAX_PREVIEW_BYTES = 50 * 1024 * 1024
MAX_PREVIEW_LINES = 1000
EvidencePath = Annotated[str, Path(pattern=r"^EV-\d+$")]


def _blobs(request: Request) -> BlobStore:
    store: BlobStore = request.app.state.blobs
    return store


Blobs = Annotated[BlobStore, Depends(_blobs)]


def _out(session: Session, items: list[Evidence]) -> list[EvidenceOut]:
    ids = [e.id for e in items]
    names = {
        pid: name
        for pid, name in session.execute(
            sa.select(Principal.id, Principal.username).where(
                Principal.id.in_({p for e in items for p in (e.collected_by, e.created_by)})
            )
        )
    }
    older = aliased(Evidence)
    replaced_by: dict[uuid.UUID, list[str]] = {}
    for old_id, code in session.execute(
        sa.select(older.supersedes_id, older.code)
        .where(older.supersedes_id.in_(ids))
        .order_by(older.code)
    ):
        if old_id is not None:
            replaced_by.setdefault(old_id, []).append(code)
    custody = dict(
        session.execute(
            sa.select(CustodyEntry.evidence_id, sa.func.count())
            .where(CustodyEntry.evidence_id.in_(ids))
            .group_by(CustodyEntry.evidence_id)
        ).all()
    )
    codes = dict(
        session.execute(
            sa.select(Evidence.id, Evidence.code).where(
                Evidence.id.in_({e.supersedes_id for e in items if e.supersedes_id})
            )
        ).all()
    )
    return [
        EvidenceOut(
            code=e.code,
            title=e.title,
            type=e.type,
            description=e.description,
            filename=e.filename,
            sha256=e.sha256,
            size_bytes=e.size_bytes,
            storage=e.storage,
            external_location=e.external_location,
            source_system=e.source_system,
            collection_method=e.collection_method,
            collected_at=e.collected_at,
            collected_by=names[e.collected_by],
            saved_by=names[e.created_by],
            saved_at=e.created_at,
            supersedes=codes[e.supersedes_id] if e.supersedes_id else None,
            superseded_by=replaced_by.get(e.id, []),
            custody_entries=custody.get(e.id, 0),
        )
        for e in items
    ]


def _find(session: Session, incident: Incident, code: str) -> Evidence:
    evidence = session.scalar(
        sa.select(Evidence).where(
            Evidence.incident_id == incident.id,
            Evidence.code == code,
            Evidence.deleted_at.is_(None),
        )
    )
    if evidence is None:
        raise HTTPException(404, "Evidence not found")
    return evidence


def _log(
    session: Session,
    evidence: Evidence,
    by: Principal,
    action: CustodyAction,
    detail: str = "",
    *,
    hash_verified: bool = False,
) -> None:
    session.add(
        CustodyEntry(
            evidence_id=evidence.id,
            by_id=by.id,
            action=action,
            detail=detail,
            hash_verified=hash_verified,
        )
    )


def _collector(session: Session, access: IncidentAccess, username: str | None) -> Principal:
    if username is None or username == access.principal.username:
        return access.principal
    principal = session.scalar(
        sa.select(Principal).where(
            Principal.username == username, Principal.kind == PrincipalKind.HUMAN
        )
    )
    if principal is None:
        raise HTTPException(422, f"No one called {username} has signed in yet")
    return principal


def _supersedes(session: Session, incident: Incident, code: str | None) -> uuid.UUID | None:
    if code is None:
        return None
    older = session.scalar(
        sa.select(Evidence.id).where(Evidence.incident_id == incident.id, Evidence.code == code)
    )
    if older is None:
        raise HTTPException(422, f"{code} is not Evidence in this Incident")
    return older


def _save(
    session: Session,
    access: IncidentAccess,
    meta: EvidenceMeta,
    *,
    filename: str | None,
    sha256: str,
    size_bytes: int,
    external_location: str | None,
    hash_verified: bool,
) -> Evidence:
    collector = _collector(session, access, meta.collected_by)
    if active_membership(session, access.incident, collector) is None:
        raise HTTPException(422, f"{collector.username} is not a member of this Incident")
    evidence = Evidence(
        incident_id=access.incident.id,
        code=next_code(session, "EV", incident_id=access.incident.id),
        title=meta.title,
        type=meta.type,
        description=meta.description,
        filename=filename,
        sha256=sha256,
        size_bytes=size_bytes,
        storage=Storage.EXTERNAL if external_location else Storage.STORED,
        external_location=external_location,
        source_system=meta.source_system,
        collection_method=meta.collection_method,
        collected_at=meta.collected_at,
        collected_by=collector.id,
        supersedes_id=_supersedes(session, access.incident, meta.supersedes),
    )
    session.add(evidence)
    session.flush()
    where = f" from {meta.source_system}" if meta.source_system else ""
    held = f" Held at {external_location}." if external_location else ""
    _log(
        session,
        evidence,
        collector,
        CustodyAction.COLLECTED,
        f"Collected{where}.{held}",
        hash_verified=hash_verified,
    )
    return evidence


def _clean_filename(raw: str | None) -> str | None:
    if not raw:
        return None
    name = PurePosixPath(PureWindowsPath(raw).name).name.strip()
    return name[:255] or None


def _meta_form(
    title: Annotated[str, Form()],
    type: Annotated[EvidenceType, Form()],
    collected_at: Annotated[AwareDatetime, Form()],
    description: Annotated[str, Form()] = "",
    source_system: Annotated[str, Form()] = "",
    collection_method: Annotated[str, Form()] = "",
    collected_by: Annotated[str | None, Form()] = None,
    supersedes: Annotated[EvidenceCode | None, Form()] = None,
) -> EvidenceMeta:
    return EvidenceMeta(
        title=title,
        type=type,
        description=description,
        source_system=source_system,
        collection_method=collection_method,
        collected_at=collected_at,
        collected_by=collected_by or None,
        supersedes=supersedes or None,
    )


@router.get("")
def list_evidence(
    access: AsViewer,
    session: DbSession,
    type: Annotated[EvidenceType | None, Query()] = None,
    collected_by: Annotated[str | None, Query()] = None,
) -> list[EvidenceOut]:
    """Evidence in the Incident, newest code first."""
    query = sa.select(Evidence).where(
        Evidence.incident_id == access.incident.id, Evidence.deleted_at.is_(None)
    )
    if type is not None:
        query = query.where(Evidence.type == type)
    if collected_by is not None:
        query = query.join(Principal, Principal.id == Evidence.collected_by).where(
            Principal.username == collected_by
        )
    items = list(session.scalars(query.order_by(Evidence.created_at.desc(), Evidence.code.desc())))
    return _out(session, items)


@router.post("", status_code=201)
def upload_evidence(
    access: AsAnalyst,
    session: DbSession,
    blobs: Blobs,
    meta: Annotated[EvidenceMeta, Depends(_meta_form)],
    file: Annotated[UploadFile, File()],
    sha256: Annotated[
        str | None,
        Form(
            pattern=r"^[0-9a-fA-F]{64}$",
            description="SHA-256 the client computed; rejected if it does not match the bytes",
        ),
    ] = None,
) -> EvidenceOut:
    """Upload a file. Bytes are stored by SHA-256, so identical content is held once."""
    digest, size = hash_stream(file.file)
    if sha256 is not None and sha256.lower() != digest:
        raise HTTPException(422, "sha256 does not match the uploaded bytes")
    blobs.put(file.file, digest)
    evidence = _save(
        session,
        access,
        meta,
        filename=_clean_filename(file.filename),
        sha256=digest,
        size_bytes=size,
        external_location=None,
        hash_verified=sha256 is not None,
    )
    session.commit()
    return _out(session, [evidence])[0]


@router.post("/register", status_code=201)
def register_evidence(body: EvidenceRegister, access: AsAnalyst, session: DbSession) -> EvidenceOut:
    """Record a large item by hash and external location without uploading it."""
    evidence = _save(
        session,
        access,
        body,
        filename=_clean_filename(body.filename),
        sha256=body.sha256,
        size_bytes=body.size_bytes,
        external_location=body.external_location,
        hash_verified=False,
    )
    session.commit()
    return _out(session, [evidence])[0]


@router.get("/{evidence_code}")
def get_evidence(evidence_code: EvidencePath, access: AsViewer, session: DbSession) -> EvidenceOut:
    return _out(session, [_find(session, access.incident, evidence_code)])[0]


def _stored(evidence: Evidence) -> None:
    if evidence.storage is Storage.EXTERNAL:
        raise HTTPException(
            409, f"The content is held outside imladris at {evidence.external_location}"
        )


def _content(blobs: BlobStore, evidence: Evidence) -> Iterator[bytes]:
    try:
        yield from blobs.open(evidence.sha256)
    except KeyError:
        raise HTTPException(404, "The stored content is missing") from None


def _open(blobs: BlobStore, evidence: Evidence) -> Iterator[bytes]:
    stream = _content(blobs, evidence)
    try:
        first = next(stream)
    except StopIteration:
        return iter(())

    def chain() -> Iterator[bytes]:
        yield first
        yield from stream

    return chain()


@router.get("/{evidence_code}/content", response_class=StreamingResponse)
def download_evidence(
    evidence_code: EvidencePath, access: AsViewer, session: DbSession, blobs: Blobs
) -> StreamingResponse:
    """Download the original bytes. Appends an `accessed` entry to the Chain of Custody."""
    evidence = _find(session, access.incident, evidence_code)
    _stored(evidence)
    stream = _open(blobs, evidence)
    _log(session, evidence, access.principal, CustodyAction.ACCESSED, "Downloaded the content.")
    session.commit()
    filename = evidence.filename or f"{evidence.code}.bin"
    return StreamingResponse(
        stream,
        media_type="application/octet-stream",
        headers={
            "Content-Disposition": f'attachment; filename="{evidence.code}-{_ascii(filename)}"',
            "X-Content-Type-Options": "nosniff",
            "Content-Length": str(evidence.size_bytes),
        },
    )


def _ascii(name: str) -> str:
    return "".join(c if c.isascii() and c.isprintable() and c not in '"\\' else "_" for c in name)


def _lines(stream: Iterator[bytes], start: int, count: int) -> tuple[list[str], int]:
    window: list[str] = []
    total = 0
    pending = b""

    def take(raw: bytes) -> None:
        nonlocal total
        total += 1
        if start <= total < start + count:
            window.append(raw.decode("utf-8", errors="replace").rstrip("\r"))

    for chunk in stream:
        pending += chunk
        *whole, pending = pending.split(b"\n")
        for raw in whole:
            take(raw)
    if pending:
        take(pending)
    return window, total


@router.get("/{evidence_code}/preview")
def preview_evidence(
    evidence_code: EvidencePath,
    access: AsViewer,
    session: DbSession,
    blobs: Blobs,
    start: Annotated[int, Query(ge=1)] = 1,
    count: Annotated[int, Query(ge=1, le=MAX_PREVIEW_LINES)] = 200,
) -> Preview:
    """Text lines of the content. Appends an `accessed` entry to the Chain of Custody."""
    evidence = _find(session, access.incident, evidence_code)
    _stored(evidence)
    if evidence.size_bytes > MAX_PREVIEW_BYTES:
        raise HTTPException(413, "Too large to preview; download it instead")
    head = next(_open(blobs, evidence), b"")
    if b"\x00" in head[:8192]:
        raise HTTPException(415, "Binary content has no text preview; download it instead")
    window, total = _lines(_open(blobs, evidence), start, count)
    _log(session, evidence, access.principal, CustodyAction.ACCESSED, "Opened content preview.")
    session.commit()
    return Preview(filename=evidence.filename, start=start, lines=window, total_lines=total)


@router.get("/{evidence_code}/custody")
def list_custody(
    evidence_code: EvidencePath, access: AsViewer, session: DbSession
) -> list[CustodyEntryOut]:
    """The Chain of Custody, oldest first. Append-only."""
    evidence = _find(session, access.incident, evidence_code)
    rows = session.execute(
        sa.select(CustodyEntry, Principal.username)
        .join(Principal, Principal.id == CustodyEntry.by_id)
        .where(CustodyEntry.evidence_id == evidence.id)
        .order_by(CustodyEntry.id)
    )
    return [
        CustodyEntryOut(
            number=n,
            occurred_at=entry.occurred_at,
            action=entry.action,
            by=by,
            detail=entry.detail,
            hash_verified=entry.hash_verified,
        )
        for n, (entry, by) in enumerate(rows, start=1)
    ]


@router.post("/{evidence_code}/custody", status_code=201)
def record_custody(
    evidence_code: EvidencePath, body: CustodyRecord, access: AsAnalyst, session: DbSession
) -> list[CustodyEntryOut]:
    """Record that the item was transferred or exported."""
    if body.action not in {CustodyAction.TRANSFERRED, CustodyAction.EXPORTED}:
        raise HTTPException(422, "Only transferred and exported are recorded by hand")
    evidence = _find(session, access.incident, evidence_code)
    if body.sha256 is not None and body.sha256 != evidence.sha256:
        raise HTTPException(422, "sha256 does not match this Evidence; nothing recorded")
    _log(
        session,
        evidence,
        access.principal,
        body.action,
        body.detail,
        hash_verified=body.sha256 is not None,
    )
    session.commit()
    return list_custody(evidence_code, access, session)


@router.post("/{evidence_code}/verify")
def verify_evidence(
    evidence_code: EvidencePath, access: AsViewer, session: DbSession, blobs: Blobs
) -> Verification:
    """Re-hash the stored bytes and compare with the recorded SHA-256; appends a custody entry."""
    evidence = _find(session, access.incident, evidence_code)
    _stored(evidence)
    digest = hashlib.sha256()
    for chunk in _content(blobs, evidence):
        digest.update(chunk)
    matches = digest.hexdigest() == evidence.sha256
    _log(
        session,
        evidence,
        access.principal,
        CustodyAction.VERIFIED,
        "Stored content re-hashed and matches." if matches else "Stored content DOES NOT MATCH.",
        hash_verified=matches,
    )
    session.commit()
    return Verification(sha256=digest.hexdigest(), matches=matches, checked_at=utcnow())
