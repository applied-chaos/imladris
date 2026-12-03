import uuid

import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.codes import next_code
from imladris.server.features.citations.models import ClaimType
from imladris.server.features.citations.schemas import CitationIn
from imladris.server.features.citations.service import add_citation
from imladris.server.features.events.models import Event
from imladris.server.features.findings.models import Finding, FindingLink, LinkTarget
from imladris.server.features.findings.schemas import FindingCitationIn, FindingIn
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Relationship


def cite_target(
    session: Session, incident: Incident, finding: Finding, body: FindingCitationIn
) -> uuid.UUID:
    if body.target.startswith("EV-"):
        citation = add_citation(
            session,
            incident,
            ClaimType.FINDING,
            finding.id,
            CitationIn(
                evidence=body.target,
                sha256=body.sha256,
                stance=body.stance,
                locator=body.locator,
                excerpt=body.excerpt,
            ),
        )
        session.flush()
        return citation.id
    if body.target.startswith("RL-"):
        target_id = session.scalar(
            sa.select(Relationship.id).where(
                Relationship.incident_id == incident.id,
                Relationship.code == body.target,
                Relationship.deleted_at.is_(None),
            )
        )
        target_type = LinkTarget.RELATIONSHIP
    elif body.target.startswith("EVT-"):
        target_id = session.scalar(
            sa.select(Event.id).where(
                Event.incident_id == incident.id,
                Event.code == body.target,
                Event.deleted_at.is_(None),
            )
        )
        target_type = LinkTarget.EVENT
    else:
        target_id = session.scalar(
            sa.select(Finding.id).where(
                Finding.incident_id == incident.id,
                Finding.code == body.target,
                Finding.deleted_at.is_(None),
            )
        )
        target_type = LinkTarget.FINDING
        if target_id == finding.id:
            raise HTTPException(
                status.HTTP_422_UNPROCESSABLE_CONTENT, f"{finding.code} cannot cite itself"
            )
    if target_id is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"{body.target} is not in this Incident"
        )
    if session.scalar(
        sa.select(FindingLink.id).where(
            FindingLink.finding_id == finding.id,
            FindingLink.target_type == target_type,
            FindingLink.target_id == target_id,
            FindingLink.deleted_at.is_(None),
        )
    ):
        raise HTTPException(status.HTTP_409_CONFLICT, f"{finding.code} already cites {body.target}")
    link = FindingLink(
        incident_id=incident.id,
        finding_id=finding.id,
        target_type=target_type,
        target_id=target_id,
        stance=body.stance,
        locator=body.locator,
        excerpt=body.excerpt,
    )
    session.add(link)
    session.flush()
    return link.id


def record_finding(session: Session, incident: Incident, body: FindingIn) -> Finding:
    finding = Finding(
        incident_id=incident.id,
        code=next_code(session, "FD", incident_id=incident.id),
        statement=body.statement,
        narrative=body.narrative,
        confidence=body.confidence,
    )
    session.add(finding)
    session.flush()
    for cite in body.citations:
        cite_target(session, incident, finding, cite)
    return finding
