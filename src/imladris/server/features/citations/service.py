import uuid
from collections.abc import Collection

import sqlalchemy as sa
from fastapi import HTTPException
from sqlalchemy.orm import Session

from imladris.server.auth import Principal
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.citations.schemas import CitationIn, CitationOut
from imladris.server.features.evidence.models import Evidence, EvidenceNamedMember
from imladris.server.features.incidents.models import Incident


def find_evidence(
    session: Session, incident: Incident, code: str, sha256: str | None = None
) -> Evidence | None:
    """Live Evidence by code, or by hash when given (the code only breaks a tie between copies)."""
    query = sa.select(Evidence).where(
        Evidence.incident_id == incident.id, Evidence.deleted_at.is_(None)
    )
    if sha256 is None:
        return session.scalars(query.where(Evidence.code == code)).first()
    return session.scalars(
        query.where(Evidence.sha256 == sha256).order_by(
            (Evidence.code == code).desc(), Evidence.code
        )
    ).first()


def add_citation(
    session: Session,
    incident: Incident,
    claim_type: ClaimType,
    claim_id: uuid.UUID,
    body: CitationIn,
) -> Citation:
    evidence = find_evidence(session, incident, body.evidence, body.sha256)
    if evidence is None:
        if body.sha256 is not None:
            raise HTTPException(
                422,
                f"No Evidence in this Incident has sha256 {body.sha256} (cited as {body.evidence})",
            )
        raise HTTPException(422, f"{body.evidence} is not Evidence in this Incident")
    evidence_id = evidence.id
    citation = Citation(
        incident_id=incident.id,
        claim_type=claim_type,
        claim_id=claim_id,
        evidence_id=evidence_id,
        stance=body.stance,
        locator=body.locator,
        excerpt=body.excerpt,
    )
    session.add(citation)
    return citation


def hidden_evidence(session: Session, viewer: Principal) -> set[uuid.UUID]:
    """Restricted Evidence the viewer is not named on."""
    named: dict[uuid.UUID, set[uuid.UUID]] = {}
    for evidence_id, principal_id in session.execute(
        sa.select(EvidenceNamedMember.evidence_id, EvidenceNamedMember.principal_id).where(
            EvidenceNamedMember.deleted_at.is_(None)
        )
    ):
        named.setdefault(evidence_id, set()).add(principal_id)
    return {e for e, who in named.items() if viewer.id not in who}


def citations_for(
    session: Session,
    claim_type: ClaimType,
    claim_ids: Collection[uuid.UUID],
    *,
    viewer: Principal | None = None,
) -> dict[uuid.UUID, list[CitationOut]]:
    """Live Citations per claim, oldest first. With a `viewer`, Restricted Evidence they are
    not named on shows its code only (#14)."""
    hidden = hidden_evidence(session, viewer) if viewer is not None else set()

    out: dict[uuid.UUID, list[CitationOut]] = {i: [] for i in claim_ids}
    rows = session.execute(
        sa.select(Citation, Evidence.code, Evidence.title, Principal.username, Evidence.id)
        .join(Evidence, Evidence.id == Citation.evidence_id)
        .join(Principal, Principal.id == Citation.created_by)
        .where(
            Citation.claim_type == claim_type,
            Citation.claim_id.in_(claim_ids),
            Citation.deleted_at.is_(None),
        )
        .order_by(Citation.created_at, Citation.id)
    )
    for c, code, title, username, evidence_id in rows:
        restricted = evidence_id in hidden
        out[c.claim_id].append(
            CitationOut(
                id=c.id,
                evidence=code,
                evidence_title="" if restricted else title,
                stance=c.stance,
                locator="" if restricted else c.locator,
                excerpt="" if restricted else c.excerpt,
                cited_by=username,
                cited_at=c.created_at,
                restricted=restricted,
            )
        )
    return out


def remove_citation(session: Session, incident: Incident, citation_id: uuid.UUID) -> None:
    citation = session.scalar(
        sa.select(Citation).where(
            Citation.id == citation_id,
            Citation.incident_id == incident.id,
            Citation.deleted_at.is_(None),
        )
    )
    if citation is None:
        raise HTTPException(404, "Citation not found")
    citation.soft_delete()
