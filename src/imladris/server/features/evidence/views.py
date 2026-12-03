import uuid

import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session, aliased

from imladris.server.audit import AuditEntry
from imladris.server.auth import Principal, usernames
from imladris.server.features.citations.models import Citation
from imladris.server.features.evidence.access import named_members
from imladris.server.features.evidence.models import CustodyEntry, Evidence
from imladris.server.features.evidence.schemas import (
    EvidenceOut,
    EvidenceView,
    RestrictedEvidenceOut,
)
from imladris.server.features.incidents.access import IncidentAccess
from imladris.server.features.incidents.audit_masks import audit_mask
from imladris.server.features.incidents.models import Incident, Membership, Role


def find_evidence(session: Session, incident: Incident, code: str) -> Evidence:
    evidence = session.scalar(
        sa.select(Evidence).where(
            Evidence.incident_id == incident.id,
            Evidence.code == code,
            Evidence.deleted_at.is_(None),
        )
    )
    if evidence is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Evidence not found")
    return evidence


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


def _hidden_audit(session: Session, access: IncidentAccess, entries: list[AuditEntry]) -> set[int]:
    """Audit entries about Restricted Evidence (or its named list) that the caller may not read."""

    def evidence_id(entry: AuditEntry) -> uuid.UUID:
        if entry.entity_type == "evidence":
            return entry.entity_id
        snapshot = entry.after or entry.before or {}
        return uuid.UUID(str(snapshot["evidence_id"]))

    ids = [evidence_id(e) for e in entries]
    named = named_members(session, ids)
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
audit_mask("evidence_named_member", _hidden_audit, ())


def evidence_views(
    session: Session, access: IncidentAccess, items: list[Evidence]
) -> list[EvidenceView]:
    ids = [e.id for e in items]
    names = usernames(session, {p for e in items for p in (e.collected_by, e.created_by)})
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
    named = named_members(session, ids)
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
