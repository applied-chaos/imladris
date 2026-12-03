import uuid
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Path, Query, status
from sqlalchemy.orm import Session

from imladris.server.auth import DbSession, Principal, PrincipalKind
from imladris.server.codes import next_code
from imladris.server.features.citations.models import Citation, ClaimType, Stance
from imladris.server.features.citations.schemas import CitationIn, CitationOut
from imladris.server.features.citations.service import (
    add_citation,
    citations_for,
    remove_citation,
)
from imladris.server.features.incidents.access import AsAnalyst, AsViewer
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import find_observation
from imladris.server.features.observations.models import Observation
from imladris.server.features.observations.schemas import ObservationCode, confidence_label
from imladris.server.features.review.models import ReviewKind, ReviewState
from imladris.server.features.review.states import claim_states
from imladris.server.features.verdicts.models import Verdict, VerdictValue
from imladris.server.features.verdicts.schemas import VerdictIn, VerdictOut

router = APIRouter(prefix="/incidents/{incident_code}", tags=["verdicts"])
CodePath = Annotated[str, Path(pattern=r"^VD-\d+$")]


def verdict_out(session: Session, items: list[Verdict], viewer: Principal) -> list[VerdictOut]:
    observations = {
        o.id: o
        for o in session.scalars(
            sa.select(Observation).where(Observation.id.in_({v.observation_id for v in items}))
        )
    }
    authors = {
        p.id: p
        for p in session.scalars(
            sa.select(Principal).where(Principal.id.in_({v.created_by for v in items}))
        )
    }
    cites = citations_for(session, ClaimType.VERDICT, [v.id for v in items], viewer=viewer)
    states = claim_states(session, ReviewKind.VERDICT, [v.id for v in items])
    return [
        VerdictOut(
            code=v.code,
            observation=observations[v.observation_id].code,
            observation_name=observations[v.observation_id].name,
            verdict=v.verdict,
            confidence=v.confidence,
            confidence_label=confidence_label(v.confidence),
            review_state=states[v.id],
            created_by=authors[v.created_by].username,
            created_by_agent=authors[v.created_by].kind == PrincipalKind.AGENT,
            created_at=v.created_at,
            citations=cites[v.id],
        )
        for v in items
    ]


def _find(session: Session, incident: Incident, code: str) -> Verdict:
    found = session.scalar(
        sa.select(Verdict).where(
            Verdict.incident_id == incident.id,
            Verdict.code == code,
            Verdict.deleted_at.is_(None),
        )
    )
    if found is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Verdict not found")
    return found


def record_verdict(session: Session, incident: Incident, code: str, body: VerdictIn) -> Verdict:
    observation = find_observation(session, incident, code)
    if not any(c.stance == Stance.SUPPORTS for c in body.citations):
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT,
            "A Verdict needs at least one supporting Citation",
        )
    verdict = Verdict(
        incident_id=incident.id,
        code=next_code(session, "VD", incident_id=incident.id),
        observation_id=observation.id,
        verdict=body.verdict,
        confidence=body.confidence,
    )
    session.add(verdict)
    session.flush()
    for cite in body.citations:
        add_citation(session, incident, ClaimType.VERDICT, verdict.id, cite)
    return verdict


@router.post("/observations/{code}/verdicts", status_code=201)
def add_verdict(
    code: Annotated[str, Path(pattern=r"^[A-Z]{2}-\d+$")],
    body: VerdictIn,
    access: AsAnalyst,
    session: DbSession,
) -> VerdictOut:
    """Declare an Observation malicious, suspicious, benign or unknown. A Verdict is a claim:
    it needs a supporting Citation, and an agent's starts proposed (ADR 0003, 0006)."""
    verdict = record_verdict(session, access.incident, code, body)
    session.commit()
    return verdict_out(session, [verdict], access.principal)[0]


@router.get("/verdicts")
def list_verdicts(
    access: AsViewer,
    session: DbSession,
    observation: Annotated[ObservationCode | None, Query()] = None,
    verdict: Annotated[VerdictValue | None, Query()] = None,
    review_state: Annotated[ReviewState | None, Query()] = None,
) -> list[VerdictOut]:
    """Verdicts in the Incident, optionally for one Observation, value or Review State."""
    query = sa.select(Verdict).where(
        Verdict.incident_id == access.incident.id, Verdict.deleted_at.is_(None)
    )
    if observation:
        query = query.where(
            Verdict.observation_id == find_observation(session, access.incident, observation).id
        )
    if verdict:
        query = query.where(Verdict.verdict == verdict)
    items = list(session.scalars(query.order_by(Verdict.code)))
    if review_state:
        states = claim_states(session, ReviewKind.VERDICT, [v.id for v in items])
        items = [v for v in items if states[v.id] is review_state]
    return verdict_out(session, items, access.principal)


@router.get("/verdicts/{code}")
def get_verdict(code: CodePath, access: AsViewer, session: DbSession) -> VerdictOut:
    return verdict_out(session, [_find(session, access.incident, code)], access.principal)[0]


@router.delete("/verdicts/{code}", status_code=204)
def withdraw_verdict(code: CodePath, access: AsAnalyst, session: DbSession) -> None:
    """Withdraw a Verdict recorded in error; it stays in the audit log."""
    verdict = _find(session, access.incident, code)
    verdict.soft_delete()
    for citation in session.scalars(
        sa.select(Citation).where(
            Citation.claim_type == ClaimType.VERDICT,
            Citation.claim_id == verdict.id,
            Citation.deleted_at.is_(None),
        )
    ):
        citation.soft_delete()
    session.commit()


@router.post("/verdicts/{code}/citations", status_code=201)
def cite_for_verdict(
    code: CodePath, body: CitationIn, access: AsAnalyst, session: DbSession
) -> CitationOut:
    """Cite an item of Evidence for a Verdict."""
    verdict = _find(session, access.incident, code)
    citation = add_citation(session, access.incident, ClaimType.VERDICT, verdict.id, body)
    session.commit()
    return next(
        c
        for c in citations_for(session, ClaimType.VERDICT, [verdict.id], viewer=access.principal)[
            verdict.id
        ]
        if c.id == citation.id
    )


@router.delete("/verdicts/{code}/citations/{citation_id}", status_code=204)
def uncite_for_verdict(
    code: CodePath, citation_id: uuid.UUID, access: AsAnalyst, session: DbSession
) -> None:
    """Withdraw a Citation; the last supporting one cannot go while the Verdict stands."""
    verdict = _find(session, access.incident, code)
    supporting = session.scalars(
        sa.select(Citation.id).where(
            Citation.claim_type == ClaimType.VERDICT,
            Citation.claim_id == verdict.id,
            Citation.stance == Stance.SUPPORTS,
            Citation.deleted_at.is_(None),
        )
    ).all()
    if supporting == [citation_id]:
        raise HTTPException(
            status.HTTP_409_CONFLICT, "A Verdict needs a supporting Citation; withdraw the Verdict"
        )
    remove_citation(session, access.incident, citation_id)
    session.commit()
