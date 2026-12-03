from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.codes import next_code
from imladris.server.features.citations.models import ClaimType, Stance
from imladris.server.features.citations.service import add_citation
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import find_observation
from imladris.server.features.verdicts.models import Verdict
from imladris.server.features.verdicts.schemas import VerdictIn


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
