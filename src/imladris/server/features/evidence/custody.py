import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.auth import DbSession, Principal
from imladris.server.features.evidence.access import may_see_content, require_content
from imladris.server.features.evidence.models import CustodyAction, CustodyEntry, Evidence
from imladris.server.features.evidence.paths import EvidencePath
from imladris.server.features.evidence.schemas import CustodyEntryOut, CustodyRecord
from imladris.server.features.evidence.views import find_evidence
from imladris.server.features.incidents.access import AsAnalyst, AsViewer

router = APIRouter()

PUBLIC_CUSTODY = {
    CustodyAction.COLLECTED,
    CustodyAction.REDACTION_CREATED,
    CustodyAction.RESTRICTION_CHANGED,
}


def log_custody(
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


@router.get("/{evidence_code}/custody")
def list_custody(
    evidence_code: EvidencePath, access: AsViewer, session: DbSession
) -> list[CustodyEntryOut]:
    """The Chain of Custody, oldest first. Append-only.

    Members who are not named on Restricted Evidence see only `collected`, `redaction_created`
    and `restriction_changed` entries; `number` keeps its true position, so gaps show.
    """
    evidence = find_evidence(session, access.incident, evidence_code)
    visible = may_see_content(session, access, evidence)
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
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            "Only transferred and exported are recorded by hand",
        )
    evidence = find_evidence(session, access.incident, evidence_code)
    require_content(session, access, evidence)
    if body.sha256 is not None and body.sha256 != evidence.sha256:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            "sha256 does not match this Evidence; nothing recorded",
        )
    log_custody(
        session,
        evidence,
        access.principal,
        body.action,
        body.detail,
        hash_verified=body.sha256 is not None,
    )
    session.commit()
    return list_custody(evidence_code, access, session)
