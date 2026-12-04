import uuid
from collections import defaultdict
from datetime import datetime
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Query, status
from sqlalchemy.orm import Session

from imladris.server.auth import DbSession, Principal, PrincipalKind
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.evidence.access import hidden_among
from imladris.server.features.evidence.models import Evidence
from imladris.server.features.graph.neighbourhood import adjacency, neighbourhood
from imladris.server.features.graph.schemas import (
    GraphCitation,
    GraphEdge,
    GraphNode,
    GraphOut,
    GraphVerdict,
    ReviewFilter,
)
from imladris.server.features.incidents.access import AsViewer, IncidentAccess
from imladris.server.features.observations.lookup import live_observations
from imladris.server.features.observations.models import Kind, Observation, Relationship
from imladris.server.features.observations.schemas import confidence_label
from imladris.server.features.review.models import ReviewKind, ReviewState
from imladris.server.features.review.states import claim_states
from imladris.server.features.verdicts.models import Verdict

router = APIRouter(prefix="/incidents/{incident_code}", tags=["graph"])

ObservationCode = Annotated[str, Query(pattern=r"^[A-Z]{2}-\d+$")]
MAX_DEPTH = 3


def _overlaps(r: Relationship, since: datetime | None, until: datetime | None) -> bool:
    """Relationships with no stated times are always in the window."""
    if since and r.stop_time and r.stop_time < since:
        return False
    return not (until and r.start_time and r.start_time > until)


def _citations(
    session: Session, access: IncidentAccess, relationships: list[Relationship]
) -> dict[uuid.UUID, list[GraphCitation]]:
    out: dict[uuid.UUID, list[GraphCitation]] = defaultdict(list)
    if not relationships:
        return out
    rows = session.execute(
        sa.select(Citation, Evidence.id, Evidence.code, Evidence.title)
        .join(Evidence, Evidence.id == Citation.evidence_id)
        .where(
            Citation.claim_type == ClaimType.RELATIONSHIP,
            Citation.claim_id.in_([r.id for r in relationships]),
            Citation.deleted_at.is_(None),
        )
        .order_by(Citation.created_at, Citation.id)
    ).all()
    hidden_ids = hidden_among(session, access.principal, {row[1] for row in rows})
    for c, evidence_id, code, title in rows:
        hidden = evidence_id in hidden_ids
        out[c.claim_id].append(
            GraphCitation(
                id=str(c.id),
                evidence=code,
                evidence_title=None if hidden else title,
                restricted=hidden,
                stance=c.stance,
                locator="" if hidden else c.locator,
                excerpt="" if hidden else c.excerpt,
            )
        )
    return out


def _verdicts(session: Session, ids: list[uuid.UUID]) -> dict[uuid.UUID, list[GraphVerdict]]:
    out: dict[uuid.UUID, list[GraphVerdict]] = {}
    rows = session.execute(
        sa.select(Verdict, Principal.username, Principal.kind)
        .join(Principal, Principal.id == Verdict.created_by)
        .where(Verdict.observation_id.in_(ids), Verdict.deleted_at.is_(None))
        .order_by(Verdict.code)
    ).all()
    vstates = claim_states(session, ReviewKind.VERDICT, [v.id for v, _, _ in rows])
    for v, who, kind in rows:
        out.setdefault(v.observation_id, []).append(
            GraphVerdict(
                code=v.code,
                verdict=v.verdict,
                review_state=vstates[v.id],
                confidence=v.confidence,
                confidence_label=confidence_label(v.confidence),
                created_by=who,
                created_by_agent=kind == PrincipalKind.AGENT,
            )
        )
    return out


@router.get("/graph")
def relationship_graph(
    access: AsViewer,
    session: DbSession,
    root: ObservationCode,
    depth: Annotated[int, Query(ge=1, le=MAX_DEPTH)] = 2,
    expand: Annotated[
        list[ObservationCode] | None, Query(description="Nodes to open a hop")
    ] = None,
    relationship_type: Annotated[
        list[str] | None, Query(alias="type", description="Only these Relationship types")
    ] = None,
    since: Annotated[datetime | None, Query(description="Window start")] = None,
    until: Annotated[datetime | None, Query(description="Window end")] = None,
    review_state: Annotated[
        ReviewFilter, Query(description="`accepted` hides proposed Observations and Relationships")
    ] = ReviewFilter.INCLUDE_PROPOSED,
) -> GraphOut:
    """The Relationship neighbourhood of an Observation, `depth` hops out, with filters.

    Rejected Observations and Relationships are never drawn; each Observation carries its
    Review State.
    """
    incident = access.incident
    everything = {
        o.id: o for o in session.scalars(sa.select(Observation).where(*live_observations(incident)))
    }
    by_code = {o.code: o for o in everything.values()}
    if root not in by_code:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Observation not found")
    obs_states = claim_states(session, ReviewKind.OBSERVATION, list(everything))
    allowed = (
        {ReviewState.ACCEPTED}
        if review_state is ReviewFilter.ACCEPTED
        else {ReviewState.ACCEPTED, ReviewState.PROPOSED}
    )
    observations = {
        i: o
        for i, o in everything.items()
        if obs_states[i] in allowed
        or (o.code == root and obs_states[i] is not ReviewState.REJECTED)
    }
    live = list(
        session.scalars(
            sa.select(Relationship)
            .where(Relationship.incident_id == incident.id, Relationship.deleted_at.is_(None))
            .order_by(Relationship.code)
        )
    )
    states = claim_states(session, ReviewKind.RELATIONSHIP, [r.id for r in live])
    live = [r for r in live if states[r.id] in allowed]
    available = sorted({r.type for r in live})
    wanted = [
        r
        for r in live
        if (not relationship_type or r.type in relationship_type)
        and _overlaps(r, since, until)
        and r.source_id in observations
        and r.target_id in observations
    ]
    adjacent = adjacency((r.source_id, r.target_id) for r in wanted)
    hood = neighbourhood(
        adjacent,
        by_code[root].id,
        depth,
        [by_code[code].id for code in expand or [] if code in by_code],
    )
    depths = hood.depths

    edges = [r for r in wanted if r.source_id in depths and r.target_id in depths]
    people = {
        pid: (name, kind)
        for pid, name, kind in session.execute(
            sa.select(Principal.id, Principal.username, Principal.kind).where(
                Principal.id.in_({r.created_by for r in edges})
            )
        )
    }
    authors = dict(
        session.execute(
            sa.select(Principal.id, Principal.kind).where(
                Principal.id.in_({observations[i].created_by for i in depths})
            )
        ).all()
    )
    cites = _citations(session, access, edges)
    verdicts = _verdicts(session, list(depths))
    ordered = sorted(depths, key=lambda i: (depths[i], observations[i].code))
    return GraphOut(
        root=root,
        depth=depth,
        nodes=[
            GraphNode(
                code=observations[i].code,
                kind=Kind(observations[i].kind),
                name=observations[i].name,
                author_kind=authors[observations[i].created_by],
                review_state=obs_states[i],
                depth=depths[i],
                hidden_neighbours=len(adjacent.get(i, set()) - depths.keys()),
                verdicts=verdicts.get(i, []),
            )
            for i in ordered
        ],
        edges=[
            GraphEdge(
                code=r.code,
                type=r.type,
                source=observations[r.source_id].code,
                target=observations[r.target_id].code,
                start_time=r.start_time,
                stop_time=r.stop_time,
                confidence=r.confidence,
                confidence_label=confidence_label(r.confidence),
                description=r.description,
                created_by=people[r.created_by][0],
                author_kind=people[r.created_by][1],
                review_state=states.get(r.id, ReviewState.ACCEPTED),
                citations=cites[r.id],
            )
            for r in edges
        ],
        total_observations=len(everything),
        next_hop_adds=hood.next_hop_adds,
        available_types=available,
    )
