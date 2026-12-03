from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Path, status
from pydantic import BaseModel, Field
from sqlalchemy.orm import Session

from imladris.server.auth import DbSession, Principal
from imladris.server.features.citations import claims
from imladris.server.features.citations.models import Citation, ClaimType, Stance
from imladris.server.features.citations.schemas import CitationIn
from imladris.server.features.citations.service import add_citation
from imladris.server.features.evidence.access import hidden_among
from imladris.server.features.evidence.models import Evidence
from imladris.server.features.incidents.access import AsAnalyst, AsViewer
from imladris.server.features.review.models import ReviewState

router = APIRouter(prefix="/incidents/{incident_code}/evidence/{evidence_code}", tags=["citations"])
EvidencePath = Annotated[str, Path(pattern=r"^EV-\d+$")]


class CitedByOut(BaseModel):
    citation_id: str
    claim_type: ClaimType
    claim: str = Field(description="Code of the claim: FD-007, RL-033, VD-002, EX-001")
    summary: str
    stance: Stance
    locator: str
    review_state: ReviewState
    cited_by: str


class CiteIn(BaseModel):
    claim: str = Field(
        pattern=r"^[A-Z]{2,3}-\d+$", description="Code of the claim that cites this Evidence"
    )
    stance: Stance = Stance.SUPPORTS
    locator: str = Field(default="", max_length=500)
    excerpt: str = Field(default="", max_length=5000)


def _evidence(session: Session, incident_id: object, code: str) -> Evidence:
    found = session.scalar(
        sa.select(Evidence).where(
            Evidence.incident_id == incident_id,
            Evidence.code == code,
            Evidence.deleted_at.is_(None),
        )
    )
    if found is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Evidence not found")
    return found


def _require_named(session: Session, evidence: Evidence, principal: Principal) -> None:
    if hidden_among(session, principal, [evidence.id]):
        raise HTTPException(
            status.HTTP_403_FORBIDDEN, "Restricted Evidence: only named members may see its content"
        )


@router.get("/cited-by")
def cited_by(evidence_code: EvidencePath, access: AsViewer, session: DbSession) -> list[CitedByOut]:
    """The claims in this Incident that cite the item, with Stance, locator and Review State.
    Restricted Evidence: only named members (the list pages show a count)."""
    evidence = _evidence(session, access.incident.id, evidence_code)
    _require_named(session, evidence, access.principal)
    rows = session.execute(
        sa.select(Citation, Principal.username)
        .join(Principal, Principal.id == Citation.created_by)
        .where(Citation.evidence_id == evidence.id, Citation.deleted_at.is_(None))
        .order_by(Citation.created_at, Citation.id)
    ).all()
    described = {
        t: claims.BY_TYPE[t].describe(session, [c.claim_id for c, _ in rows if c.claim_type == t])
        for t in {c.claim_type for c, _ in rows}
    }
    out: list[CitedByOut] = []
    for c, who in rows:
        info = described[c.claim_type].get(c.claim_id)
        if info is None:
            continue
        out.append(
            CitedByOut(
                citation_id=str(c.id),
                claim_type=c.claim_type,
                claim=info.code,
                summary=info.summary,
                stance=c.stance,
                locator=c.locator,
                review_state=info.review_state,
                cited_by=who,
            )
        )
    return out


@router.post("/cite", status_code=201)
def cite(
    evidence_code: EvidencePath, body: CiteIn, access: AsAnalyst, session: DbSession
) -> CitedByOut:
    """Cite this item for an existing claim: a Relationship, Finding, Verdict, Observation or
    Reference Data link, by its code."""
    evidence = _evidence(session, access.incident.id, evidence_code)
    _require_named(session, evidence, access.principal)
    found = claims.find_claim(session, access.incident.id, body.claim)
    if found is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"{body.claim} is not a claim in this Incident"
        )
    claim_type, claim_id = found
    citation = add_citation(
        session,
        access.incident,
        claim_type,
        claim_id,
        CitationIn(
            evidence=evidence_code, stance=body.stance, locator=body.locator, excerpt=body.excerpt
        ),
    )
    session.commit()
    info = claims.BY_TYPE[claim_type].describe(session, [claim_id])[claim_id]
    return CitedByOut(
        citation_id=str(citation.id),
        claim_type=claim_type,
        claim=info.code,
        summary=info.summary,
        stance=citation.stance,
        locator=citation.locator,
        review_state=info.review_state,
        cited_by=access.principal.username,
    )
