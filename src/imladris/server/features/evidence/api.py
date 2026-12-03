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

from imladris.server.audit import AuditEntry, utcnow
from imladris.server.auth import DbSession, Principal, PrincipalKind
from imladris.server.blobs import BlobStore, hash_stream, lock_blob
from imladris.server.codes import next_code
from imladris.server.features.citations.models import Citation
from imladris.server.features.evidence.models import (
    CustodyAction,
    CustodyEntry,
    Evidence,
    EvidenceNamedMember,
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
    EvidenceView,
    Preview,
    RestrictedEvidenceOut,
    Restriction,
    Verification,
)
from imladris.server.features.incidents.access import (
    AsAnalyst,
    AsLead,
    AsViewer,
    IncidentAccess,
    active_membership,
)
from imladris.server.features.incidents.audit_masks import audit_mask
from imladris.server.features.incidents.member_access import restricted_names_source
from imladris.server.features.incidents.models import Incident, Membership, Role

router = APIRouter(prefix="/incidents/{incident_code}/evidence", tags=["evidence"])

MAX_PREVIEW_BYTES = 50 * 1024 * 1024
MAX_PREVIEW_LINES = 1000
PUBLIC_CUSTODY = {CustodyAction.COLLECTED, CustodyAction.REDACTION_CREATED}
EvidencePath = Annotated[str, Path(pattern=r"^EV-\d+$")]


def _blobs(request: Request) -> BlobStore:
    store: BlobStore = request.app.state.blobs
    return store


Blobs = Annotated[BlobStore, Depends(_blobs)]


def _named(session: Session, ids: list[uuid.UUID]) -> dict[uuid.UUID, dict[uuid.UUID, str]]:
    named: dict[uuid.UUID, dict[uuid.UUID, str]] = {}
    for evidence_id, principal_id, username in session.execute(
        sa.select(EvidenceNamedMember.evidence_id, Principal.id, Principal.username)
        .join(Principal, Principal.id == EvidenceNamedMember.principal_id)
        .where(EvidenceNamedMember.evidence_id.in_(ids), EvidenceNamedMember.deleted_at.is_(None))
        .order_by(Principal.username)
    ):
        named.setdefault(evidence_id, {})[principal_id] = username
    return named


def _leads(session: Session, incident: Incident) -> list[str]:
    return list(
        session.scalars(
            sa.select(Principal.username)
            .join(Membership, Membership.principal_id == Principal.id)
            .where(
                Membership.incident_id == incident.id,
                Membership.role == Role.LEAD,
                Membership.deleted_at.is_(None),
            )
            .order_by(Principal.username)
        )
    )


def _may_see_content(session: Session, access: IncidentAccess, evidence: Evidence) -> bool:
    named = _named(session, [evidence.id]).get(evidence.id)
    return named is None or access.principal.id in named


def _require_content(session: Session, access: IncidentAccess, evidence: Evidence) -> None:
    if not _may_see_content(session, access, evidence):
        raise HTTPException(403, "Restricted Evidence: only named members may see its content")


def _hidden_audit(session: Session, access: IncidentAccess, entries: list[AuditEntry]) -> set[int]:
    """Audit entries about Restricted Evidence (or its named list) that the caller may not read."""

    def evidence_id(entry: AuditEntry) -> uuid.UUID:
        if entry.entity_type == "evidence":
            return entry.entity_id
        snapshot = entry.after or entry.before or {}
        return uuid.UUID(str(snapshot["evidence_id"]))

    ids = [evidence_id(e) for e in entries]
    named = _named(session, ids)
    return {
        e.id
        for e, evidence in zip(entries, ids, strict=True)
        if evidence in named
        and access.principal.id not in named[evidence]
        and (e.entity_type == "evidence" or access.role is not Role.LEAD)
    }


_EVIDENCE_PUBLIC_FIELDS = (
    "id",
    "incident_id",
    "code",
    "sha256",
    "size_bytes",
    "collected_at",
    "collected_by",
    "created_at",
    "created_by",
    "deleted_at",
    "deleted_by",
)
audit_mask("evidence", _hidden_audit, _EVIDENCE_PUBLIC_FIELDS)
audit_mask("evidence_named_member", _hidden_audit)


@restricted_names_source
def _restricted_names(session: Session, access: IncidentAccess) -> dict[str, list[str]]:
    rows = session.execute(
        sa.select(Principal.username, Evidence.code)
        .join(EvidenceNamedMember, EvidenceNamedMember.principal_id == Principal.id)
        .join(Evidence, Evidence.id == EvidenceNamedMember.evidence_id)
        .where(
            EvidenceNamedMember.incident_id == access.incident.id,
            EvidenceNamedMember.deleted_at.is_(None),
            Evidence.deleted_at.is_(None),
        )
        .order_by(Evidence.code)
    )
    names: dict[str, list[str]] = {}
    for username, code in rows:
        if access.role is Role.LEAD or username == access.principal.username:
            names.setdefault(username, []).append(code)
    return names


def _out(session: Session, access: IncidentAccess, items: list[Evidence]) -> list[EvidenceView]:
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
    copies: dict[uuid.UUID, list[str]] = {}
    for original_id, code in session.execute(
        sa.select(older.redacted_from_id, older.code)
        .where(older.redacted_from_id.in_(ids), older.deleted_at.is_(None))
        .order_by(older.code)
    ):
        if original_id is not None:
            copies.setdefault(original_id, []).append(code)
    custody = dict(
        session.execute(
            sa.select(CustodyEntry.evidence_id, sa.func.count())
            .where(CustodyEntry.evidence_id.in_(ids))
            .group_by(CustodyEntry.evidence_id)
        ).all()
    )
    cited = dict(
        session.execute(
            sa.select(Citation.evidence_id, sa.func.count())
            .where(Citation.evidence_id.in_(ids), Citation.deleted_at.is_(None))
            .group_by(Citation.evidence_id)
        ).all()
    )
    linked = {e.supersedes_id for e in items if e.supersedes_id} | {
        e.redacted_from_id for e in items if e.redacted_from_id
    }
    codes = dict(
        session.execute(sa.select(Evidence.id, Evidence.code).where(Evidence.id.in_(linked))).all()
    )
    named = _named(session, ids)
    leads = _leads(session, access.incident) if named else []
    out: list[EvidenceView] = []
    for e in items:
        shared = {
            "code": e.code,
            "sha256": e.sha256,
            "size_bytes": e.size_bytes,
            "collected_at": e.collected_at,
            "collected_by": names[e.collected_by],
            "supersedes": codes[e.supersedes_id] if e.supersedes_id else None,
            "superseded_by": replaced_by.get(e.id, []),
            "redacted_from": codes[e.redacted_from_id] if e.redacted_from_id else None,
            "redacted_copies": copies.get(e.id, []),
            "custody_entries": custody.get(e.id, 0),
            "cited_by": cited.get(e.id, 0),
        }
        who = named.get(e.id, {})
        if e.id in named and access.principal.id not in who:
            out.append(
                RestrictedEvidenceOut(
                    **shared,
                    leads=leads,
                    named_members=list(who.values()) if access.role is Role.LEAD else [],
                )
            )
            continue
        out.append(
            EvidenceOut(
                **shared,
                title=e.title,
                type=e.type,
                description=e.description,
                filename=e.filename,
                storage=e.storage,
                external_location=e.external_location,
                source_system=e.source_system,
                collection_method=e.collection_method,
                saved_by=names[e.created_by],
                saved_at=e.created_at,
                restricted=e.id in named,
                named_members=list(who.values()),
            )
        )
    return out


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
    redacted_from: Evidence | None = None,
) -> Evidence:
    collector = _collector(session, access, meta.collected_by)
    if active_membership(session, access.incident, collector) is None:
        raise HTTPException(422, f"{collector.username} is not a member of this Incident")
    named = (
        _members_named(session, access.incident, meta.restricted_to, access.principal, collector)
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
        supersedes_id=_supersedes(session, access.incident, meta.supersedes),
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


def _members_named(
    session: Session, incident: Incident, usernames: list[str], *always: Principal
) -> list[Principal]:
    """The named members: the given usernames plus `always`, each an active Incident member."""
    people: dict[uuid.UUID, Principal] = {p.id: p for p in always}
    for username in usernames:
        principal = session.scalar(sa.select(Principal).where(Principal.username == username))
        if principal is None or active_membership(session, incident, principal) is None:
            raise HTTPException(422, f"{username} is not a member of this Incident")
        people[principal.id] = principal
    return list(people.values())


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
    restricted_to: Annotated[list[str] | None, Form()] = None,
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
        restricted_to=restricted_to or [],
    )


@router.get("")
def list_evidence(
    access: AsViewer,
    session: DbSession,
    type: Annotated[EvidenceType | None, Query()] = None,
    collected_by: Annotated[str | None, Query()] = None,
) -> list[EvidenceView]:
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
    return _out(session, access, items)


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
    return _out(session, access, [evidence])[0]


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
        raise HTTPException(422, "sha256 does not match the uploaded bytes")
    if redacted_from is not None and digest == redacted_from.sha256:
        raise HTTPException(422, "The redacted copy is identical to the original")
    lock_blob(session, digest)
    blobs.put(file.file, digest)
    return _save(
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
    original = _find(session, access.incident, evidence_code)
    _require_content(session, access, original)
    copy = _store_upload(session, access, blobs, meta, file, None, redacted_from=original)
    _log(
        session,
        original,
        access.principal,
        CustodyAction.REDACTION_CREATED,
        f"Produced {copy.code}.",
    )
    session.commit()
    return _out(session, access, [copy])[0]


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
    return _out(session, access, [evidence])[0]


@router.get("/{evidence_code}")
def get_evidence(evidence_code: EvidencePath, access: AsViewer, session: DbSession) -> EvidenceView:
    return _out(session, access, [_find(session, access.incident, evidence_code)])[0]


def _set_named(
    session: Session, access: IncidentAccess, evidence: Evidence, usernames: list[str]
) -> None:
    wanted = {p.id: p for p in _members_named(session, access.incident, usernames)}
    current = session.scalars(
        sa.select(EvidenceNamedMember).where(
            EvidenceNamedMember.evidence_id == evidence.id,
            EvidenceNamedMember.deleted_at.is_(None),
        )
    ).all()
    for row in current:
        if row.principal_id in wanted:
            del wanted[row.principal_id]
        else:
            row.soft_delete()
    for principal in wanted.values():
        session.add(
            EvidenceNamedMember(
                incident_id=access.incident.id, evidence_id=evidence.id, principal_id=principal.id
            )
        )


@router.put("/{evidence_code}/restriction")
def restrict_evidence(
    evidence_code: EvidencePath, body: Restriction, access: AsLead, session: DbSession
) -> EvidenceView:
    """Restrict the content to exactly these named members. Lead only; replaces any earlier list.

    Other members still see that the item exists and its hash. The Evidence row itself is not
    changed; the change is recorded in the audit log.
    """
    evidence = _find(session, access.incident, evidence_code)
    _set_named(session, access, evidence, body.named_members)
    session.commit()
    return _out(session, access, [evidence])[0]


@router.delete("/{evidence_code}/restriction")
def lift_restriction(
    evidence_code: EvidencePath, access: AsLead, session: DbSession
) -> EvidenceView:
    """Make the content visible to every member again. Lead only."""
    evidence = _find(session, access.incident, evidence_code)
    for row in session.scalars(
        sa.select(EvidenceNamedMember).where(
            EvidenceNamedMember.evidence_id == evidence.id,
            EvidenceNamedMember.deleted_at.is_(None),
        )
    ):
        row.soft_delete()
    session.commit()
    return _out(session, access, [evidence])[0]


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
    _require_content(session, access, evidence)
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
    _require_content(session, access, evidence)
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
    """The Chain of Custody, oldest first. Append-only.

    Members who are not named on Restricted Evidence see only `collected` and
    `redaction_created` entries; `number` keeps its true position, so gaps show.
    """
    evidence = _find(session, access.incident, evidence_code)
    visible = _may_see_content(session, access, evidence)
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
        if visible or entry.action in PUBLIC_CUSTODY
    ]


@router.post("/{evidence_code}/custody", status_code=201)
def record_custody(
    evidence_code: EvidencePath, body: CustodyRecord, access: AsAnalyst, session: DbSession
) -> list[CustodyEntryOut]:
    """Record that the item was transferred or exported."""
    if body.action not in {CustodyAction.TRANSFERRED, CustodyAction.EXPORTED}:
        raise HTTPException(422, "Only transferred and exported are recorded by hand")
    evidence = _find(session, access.incident, evidence_code)
    _require_content(session, access, evidence)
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
    _require_content(session, access, evidence)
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
