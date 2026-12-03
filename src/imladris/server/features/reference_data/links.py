import uuid
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Path, Query
from sqlalchemy.orm import Session

from imladris.server.auth import DbSession, Principal
from imladris.server.codes import next_code
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.citations.schemas import CitationIn, CitationOut
from imladris.server.features.citations.service import (
    add_citation,
    citations_for,
    remove_citation,
)
from imladris.server.features.incidents.access import AsAnalyst, AsViewer
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Observation
from imladris.server.features.observations.schemas import confidence_label
from imladris.server.features.reference_data import sources
from imladris.server.features.reference_data.models import (
    LinkType,
    ReferenceItem,
    ReferenceLink,
    SourceType,
)
from imladris.server.features.reference_data.schemas import LinkIn, LinkOut
from imladris.server.features.reference_data.service import find_item, related
from imladris.server.features.reference_data.sources import SourceName
from imladris.server.features.review.models import ReviewKind
from imladris.server.features.review.states import claim_states

router = APIRouter(prefix="/incidents/{incident_code}", tags=["reference-data"])
LinkPath = Annotated[str, Path(pattern=r"^RL-\d+$")]


def _source_names(
    session: Session, incident: Incident, links: list[ReferenceLink]
) -> dict[uuid.UUID, SourceName]:
    out: dict[uuid.UUID, SourceName] = {}
    obs = [x.source_id for x in links if x.source_type == SourceType.OBSERVATION]
    for o in session.scalars(sa.select(Observation).where(Observation.id.in_(obs))):
        out[o.id] = SourceName(o.code, o.name)
    for kind, resolver in sources.NAMERS.items():
        ids = [x.source_id for x in links if x.source_type == kind]
        if ids:
            out.update(resolver(session, ids))
    return out


def link_out(
    session: Session, incident: Incident, links: list[ReferenceLink], viewer: Principal
) -> list[LinkOut]:
    names = _source_names(session, incident, links)
    refs = {
        r.id: r
        for r in session.scalars(
            sa.select(ReferenceItem).where(ReferenceItem.id.in_({x.reference_id for x in links}))
        )
    }
    authors = dict(
        session.execute(
            sa.select(Principal.id, Principal.username).where(
                Principal.id.in_({x.created_by for x in links})
            )
        ).all()
    )
    cites = citations_for(session, ClaimType.REFERENCE_LINK, [x.id for x in links], viewer=viewer)
    states = claim_states(session, ReviewKind.REFERENCE_LINK, [x.id for x in links])
    return [
        LinkOut(
            code=x.code,
            type=x.type,
            source_type=x.source_type,
            source=names[x.source_id][0],
            source_name=names[x.source_id][1],
            reference=related(refs[x.reference_id]),
            confidence=x.confidence,
            confidence_label=confidence_label(x.confidence),
            description=x.description,
            review_state=states[x.id],
            created_by=authors[x.created_by],
            created_at=x.created_at,
            citations=cites[x.id],
        )
        for x in links
    ]


def _find(session: Session, incident: Incident, code: str) -> ReferenceLink:
    found = session.scalar(
        sa.select(ReferenceLink).where(
            ReferenceLink.incident_id == incident.id,
            ReferenceLink.code == code,
            ReferenceLink.deleted_at.is_(None),
        )
    )
    if found is None:
        raise HTTPException(404, "Link not found")
    return found


@router.post("/reference-links", status_code=201)
def create_link(body: LinkIn, access: AsAnalyst, session: DbSession) -> LinkOut:
    """Record that a Threat Actor is `attributed-to` an Intrusion Set, or that a Threat Actor,
    Event or Finding `uses` an Attack Pattern. A claim with its own Citations and Review State."""
    incident = access.incident
    source = sources.resolve(session, incident, body.source)
    try:
        item = find_item(session, body.reference)
    except HTTPException:
        raise HTTPException(422, f"{body.reference} is not in Reference Data") from None
    link = add_link(
        session,
        incident,
        source,
        body.type,
        item,
        confidence=body.confidence,
        description=body.description,
    )
    for cite in body.citations:
        add_citation(session, incident, ClaimType.REFERENCE_LINK, link.id, cite)
    session.commit()
    return link_out(session, incident, [link], access.principal)[0]


def add_link(
    session: Session,
    incident: Incident,
    source: sources.Source,
    link_type: LinkType,
    item: ReferenceItem,
    *,
    confidence: int | None = None,
    description: str = "",
) -> ReferenceLink:
    """Record a link, refusing a pair the kinds do not allow or a repeat of a live one."""
    sources.check_pair(link_type, source, item.kind)
    clash = session.scalar(
        sa.select(ReferenceLink.code).where(
            ReferenceLink.incident_id == incident.id,
            ReferenceLink.deleted_at.is_(None),
            ReferenceLink.type == link_type,
            ReferenceLink.source_type == source.type,
            ReferenceLink.source_id == source.id,
            ReferenceLink.reference_id == item.id,
        )
    )
    if clash:
        raise HTTPException(409, f"Already recorded in this Incident as {clash}")
    link = ReferenceLink(
        incident_id=incident.id,
        code=next_code(session, "RL", incident_id=incident.id),
        type=link_type,
        source_type=source.type,
        source_id=source.id,
        reference_id=item.id,
        confidence=confidence,
        description=description,
    )
    session.add(link)
    session.flush()
    return link


def remove_link(session: Session, link: ReferenceLink) -> None:
    link.soft_delete()
    for citation in session.scalars(
        sa.select(Citation).where(
            Citation.claim_type == ClaimType.REFERENCE_LINK,
            Citation.claim_id == link.id,
            Citation.deleted_at.is_(None),
        )
    ):
        citation.soft_delete()


@router.get("/reference-links")
def list_links(
    access: AsViewer,
    session: DbSession,
    source: Annotated[str | None, Query(pattern=r"^[A-Z]{2,3}-\d+$")] = None,
    reference: Annotated[str | None, Query(description="REF- code or ATT&CK id")] = None,
) -> list[LinkOut]:
    """Links from this Incident's records to Reference Data, optionally for one record or item."""
    incident = access.incident
    query = sa.select(ReferenceLink).where(
        ReferenceLink.incident_id == incident.id, ReferenceLink.deleted_at.is_(None)
    )
    if source:
        src = sources.resolve(session, incident, source)
        query = query.where(
            ReferenceLink.source_type == src.type, ReferenceLink.source_id == src.id
        )
    if reference:
        query = query.where(ReferenceLink.reference_id == find_item(session, reference).id)
    return link_out(
        session,
        incident,
        list(session.scalars(query.order_by(ReferenceLink.code))),
        access.principal,
    )


@router.delete("/reference-links/{code}", status_code=204)
def delete_link(code: LinkPath, access: AsAnalyst, session: DbSession) -> None:
    """Remove a link recorded in error; it stays in the audit log."""
    remove_link(session, _find(session, access.incident, code))
    session.commit()


@router.post("/reference-links/{code}/citations", status_code=201)
def cite_link(
    code: LinkPath, body: CitationIn, access: AsAnalyst, session: DbSession
) -> CitationOut:
    """Cite an item of Evidence for a link."""
    link = _find(session, access.incident, code)
    citation = add_citation(session, access.incident, ClaimType.REFERENCE_LINK, link.id, body)
    session.commit()
    return next(
        c
        for c in citations_for(
            session, ClaimType.REFERENCE_LINK, [link.id], viewer=access.principal
        )[link.id]
        if c.id == citation.id
    )


@router.delete("/reference-links/{code}/citations/{citation_id}", status_code=204)
def uncite_link(
    code: LinkPath, citation_id: uuid.UUID, access: AsAnalyst, session: DbSession
) -> None:
    _find(session, access.incident, code)
    remove_citation(session, access.incident, citation_id)
    session.commit()
