import uuid
from pathlib import PurePosixPath, PureWindowsPath
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, Depends, File, Form, HTTPException, Query, UploadFile, status
from pydantic import AwareDatetime
from sqlalchemy.orm import Session

from imladris.server.auth import DbSession, Principal, PrincipalKind
from imladris.server.blobs import BlobStore, hash_stream, lock_blob
from imladris.server.codes import next_code
from imladris.server.features.evidence import content, custody, restriction
from imladris.server.features.evidence.access import require_content
from imladris.server.features.evidence.content import Blobs
from imladris.server.features.evidence.custody import log_custody
from imladris.server.features.evidence.models import (
    CustodyAction,
    Evidence,
    EvidenceNamedMember,
    EvidenceType,
    Storage,
)
from imladris.server.features.evidence.paths import EvidencePath
from imladris.server.features.evidence.restriction import members_named
from imladris.server.features.evidence.schemas import (
    EvidenceCode,
    EvidenceMeta,
    EvidenceRegister,
    EvidenceView,
)
from imladris.server.features.evidence.views import evidence_views, find_evidence
from imladris.server.features.incidents.access import (
    AsAnalyst,
    AsViewer,
    IncidentAccess,
    active_membership,
)

router = APIRouter(prefix="/incidents/{incident_code}/evidence", tags=["evidence"])
router.include_router(restriction.router)
router.include_router(content.router)
router.include_router(custody.router)


def _collector(session: Session, access: IncidentAccess, username: str | None) -> Principal:
    if username is None or username == access.principal.username:
        return access.principal
    principal = session.scalar(
        sa.select(Principal).where(
            Principal.username == username, Principal.kind == PrincipalKind.HUMAN
        )
    )
    if principal is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"No one called {username} has signed in yet"
        )
    return principal


def _supersedes(session: Session, access: IncidentAccess, code: str | None) -> uuid.UUID | None:
    if code is None:
        return None
    older = session.scalar(
        sa.select(Evidence).where(
            Evidence.incident_id == access.incident.id,
            Evidence.code == code,
            Evidence.deleted_at.is_(None),
        )
    )
    if older is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"{code} is not Evidence in this Incident"
        )
    require_content(session, access, older)
    return older.id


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
    redacted_from: Evidence | None = None,
) -> Evidence:
    collector = _collector(session, access, meta.collected_by)
    if active_membership(session, access.incident, collector) is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            f"{collector.username} is not a member of this Incident",
        )
    named = (
        members_named(session, access.incident, meta.restricted_to, access.principal, collector)
        if meta.restricted_to
        else []
    )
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
        supersedes_id=_supersedes(session, access, meta.supersedes),
        redacted_from_id=redacted_from.id if redacted_from else None,
    )
    session.add(evidence)
    session.flush()
    for principal in named:
        session.add(
            EvidenceNamedMember(
                incident_id=access.incident.id, evidence_id=evidence.id, principal_id=principal.id
            )
        )
    by = f" by {collector.username}" if collector.id != access.principal.id else ""
    held = f" Held at {external_location}." if external_location else ""
    log_custody(
        session,
        evidence,
        access.principal,
        CustodyAction.COLLECTED,
        f"Collected{by} from {meta.source_system}.{held}",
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
    evidence_type: Annotated[EvidenceType, Form(alias="type")],
    collected_at: Annotated[AwareDatetime, Form()],
    source_system: Annotated[str, Form(pattern=r"\S", max_length=500)],
    collection_method: Annotated[str, Form(pattern=r"\S", max_length=500)],
    description: Annotated[str, Form()] = "",
    collected_by: Annotated[str | None, Form()] = None,
    supersedes: Annotated[EvidenceCode | None, Form()] = None,
    restricted_to: Annotated[list[str] | None, Form()] = None,
) -> EvidenceMeta:
    return EvidenceMeta(
        title=title,
        type=evidence_type,
        description=description,
        source_system=source_system,
        collection_method=collection_method,
        collected_at=collected_at,
        collected_by=collected_by or None,
        supersedes=supersedes or None,
        restricted_to=restricted_to or [],
    )


@router.get("")
def list_evidence(
    access: AsViewer,
    session: DbSession,
    evidence_type: Annotated[EvidenceType | None, Query(alias="type")] = None,
    collected_by: Annotated[str | None, Query()] = None,
) -> list[EvidenceView]:
    """Evidence in the Incident, newest code first."""
    query = sa.select(Evidence).where(
        Evidence.incident_id == access.incident.id, Evidence.deleted_at.is_(None)
    )
    if evidence_type is not None:
        query = query.where(Evidence.type == evidence_type)
    if collected_by is not None:
        query = query.join(Principal, Principal.id == Evidence.collected_by).where(
            Principal.username == collected_by
        )
    items = list(session.scalars(query.order_by(Evidence.created_at.desc(), Evidence.code.desc())))
    return evidence_views(session, access, items)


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
) -> EvidenceView:
    """Upload a file. Bytes are stored by SHA-256, so identical content is held once."""
    evidence = _store_upload(session, access, blobs, meta, file, sha256)
    session.commit()
    return evidence_views(session, access, [evidence])[0]


def _store_upload(
    session: Session,
    access: IncidentAccess,
    blobs: BlobStore,
    meta: EvidenceMeta,
    file: UploadFile,
    sha256: str | None,
    redacted_from: Evidence | None = None,
) -> Evidence:
    digest, size = hash_stream(file.file)
    if sha256 is not None and sha256.lower() != digest:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, "sha256 does not match the uploaded bytes"
        )
    if redacted_from is not None and digest == redacted_from.sha256:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, "The redacted copy is identical to the original"
        )
    lock_blob(session, digest)
    evidence = _save(
        session,
        access,
        meta,
        filename=_clean_filename(file.filename),
        sha256=digest,
        size_bytes=size,
        external_location=None,
        hash_verified=sha256 is not None,
        redacted_from=redacted_from,
    )
    blobs.put(file.file, digest)
    return evidence


@router.post("/{evidence_code}/redactions", status_code=201)
def create_redaction(
    evidence_code: EvidencePath,
    access: AsAnalyst,
    session: DbSession,
    blobs: Blobs,
    meta: Annotated[EvidenceMeta, Depends(_meta_form)],
    file: Annotated[UploadFile, File()],
) -> EvidenceView:
    """Upload a copy with sensitive content removed as a new item, linked `redacted_from`.

    The original is not changed; its Chain of Custody gains a `redaction_created` entry. Only
    someone who may see the original's content can do this. The copy is not restricted unless
    `restricted_to` says so.
    """
    original = find_evidence(session, access.incident, evidence_code)
    require_content(session, access, original)
    copy = _store_upload(session, access, blobs, meta, file, None, redacted_from=original)
    log_custody(
        session,
        original,
        access.principal,
        CustodyAction.REDACTION_CREATED,
        f"Produced {copy.code}.",
    )
    session.commit()
    return evidence_views(session, access, [copy])[0]


@router.post("/register", status_code=201)
def register_evidence(
    body: EvidenceRegister, access: AsAnalyst, session: DbSession
) -> EvidenceView:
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
    return evidence_views(session, access, [evidence])[0]


@router.get("/{evidence_code}")
def get_evidence(evidence_code: EvidencePath, access: AsViewer, session: DbSession) -> EvidenceView:
    return evidence_views(
        session, access, [find_evidence(session, access.incident, evidence_code)]
    )[0]
