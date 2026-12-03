import hashlib
from collections.abc import Iterator
from typing import Annotated

from fastapi import APIRouter, Depends, HTTPException, Query, Request, status
from fastapi.responses import StreamingResponse

from imladris.server.audit import utcnow
from imladris.server.auth import DbSession
from imladris.server.blobs import BlobStore
from imladris.server.features.evidence.access import require_content
from imladris.server.features.evidence.custody import log_custody
from imladris.server.features.evidence.models import CustodyAction, Evidence, Storage
from imladris.server.features.evidence.paths import EvidencePath
from imladris.server.features.evidence.schemas import Preview, Verification
from imladris.server.features.evidence.views import find_evidence
from imladris.server.features.incidents.access import AsViewer

router = APIRouter()

MAX_PREVIEW_BYTES = 50 * 1024 * 1024
MAX_PREVIEW_LINES = 1000


def _blobs(request: Request) -> BlobStore:
    store: BlobStore = request.app.state.blobs
    return store


Blobs = Annotated[BlobStore, Depends(_blobs)]


def _require_stored(evidence: Evidence) -> None:
    if evidence.storage is Storage.EXTERNAL:
        raise HTTPException(
            status.HTTP_409_CONFLICT,
            f"The content is held outside imladris at {evidence.external_location}",
        )


def _stream_blob(blobs: BlobStore, evidence: Evidence) -> Iterator[bytes]:
    try:
        yield from blobs.open(evidence.sha256)
    except KeyError:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "The stored content is missing") from None


def _stream_after_first_chunk(blobs: BlobStore, evidence: Evidence) -> Iterator[bytes]:
    """Reads the first chunk now, so a missing blob is a 404 before the response starts."""
    stream = _stream_blob(blobs, evidence)
    try:
        first = next(stream)
    except StopIteration:
        return iter(())

    def chain() -> Iterator[bytes]:
        yield first
        yield from stream

    return chain()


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


@router.get("/{evidence_code}/content", response_class=StreamingResponse)
def download_evidence(
    evidence_code: EvidencePath, access: AsViewer, session: DbSession, blobs: Blobs
) -> StreamingResponse:
    """Download the original bytes. Appends an `accessed` entry to the Chain of Custody."""
    evidence = find_evidence(session, access.incident, evidence_code)
    require_content(session, access, evidence)
    _require_stored(evidence)
    stream = _stream_after_first_chunk(blobs, evidence)
    log_custody(
        session, evidence, access.principal, CustodyAction.ACCESSED, "Downloaded the content."
    )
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
    evidence = find_evidence(session, access.incident, evidence_code)
    require_content(session, access, evidence)
    _require_stored(evidence)
    if evidence.size_bytes > MAX_PREVIEW_BYTES:
        raise HTTPException(
            status.HTTP_413_CONTENT_TOO_LARGE, "Too large to preview; download it instead"
        )
    head = next(_stream_after_first_chunk(blobs, evidence), b"")
    if b"\x00" in head[:8192]:
        raise HTTPException(
            status.HTTP_415_UNSUPPORTED_MEDIA_TYPE,
            "Binary content has no text preview; download it instead",
        )
    window, total = _lines(_stream_after_first_chunk(blobs, evidence), start, count)
    log_custody(
        session, evidence, access.principal, CustodyAction.ACCESSED, "Opened content preview."
    )
    session.commit()
    return Preview(filename=evidence.filename, start=start, lines=window, total_lines=total)


@router.post("/{evidence_code}/verify")
def verify_evidence(
    evidence_code: EvidencePath, access: AsViewer, session: DbSession, blobs: Blobs
) -> Verification:
    """Re-hash the stored bytes and compare with the recorded SHA-256; appends a custody entry."""
    evidence = find_evidence(session, access.incident, evidence_code)
    require_content(session, access, evidence)
    _require_stored(evidence)
    digest = hashlib.sha256()
    for chunk in _stream_blob(blobs, evidence):
        digest.update(chunk)
    matches = digest.hexdigest() == evidence.sha256
    log_custody(
        session,
        evidence,
        access.principal,
        CustodyAction.VERIFIED,
        "Stored content re-hashed and matches." if matches else "Stored content DOES NOT MATCH.",
        hash_verified=matches,
    )
    session.commit()
    return Verification(sha256=digest.hexdigest(), matches=matches, checked_at=utcnow())
