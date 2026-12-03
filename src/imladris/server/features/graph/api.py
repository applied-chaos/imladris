import uuid
from collections import defaultdict
from datetime import datetime
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Query
from sqlalchemy.orm import Session

from imladris.server.auth import DbSession, Principal, PrincipalKind
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.evidence.models import Evidence, EvidenceNamedMember
from imladris.server.features.graph.schemas import (
    GraphCitation,
    GraphEdge,
    GraphNode,
    GraphOut,
    GraphVerdict,
    ReviewFilter,
)
from imladris.server.features.incidents.access import AsViewer, IncidentAccess
from imladris.server.features.observations.models import Kind, Observation, Relationship
from imladris.server.features.observations.schemas import confidence_label
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState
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
    named: dict[uuid.UUID, set[uuid.UUID]] = defaultdict(set)
    for evidence_id, principal_id in session.execute(
        sa.select(EvidenceNamedMember.evidence_id, EvidenceNamedMember.principal_id).where(
            EvidenceNamedMember.evidence_id.in_({row[1] for row in rows}),
            EvidenceNamedMember.deleted_at.is_(None),
        )
    ):
        named[evidence_id].add(principal_id)
    for c, evidence_id, code, title in rows:
        hidden = evidence_id in named and access.principal.id not in named[evidence_id]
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
    type: Annotated[list[str] | None, Query(description="Only these Relationship types")] = None,
    since: Annotated[datetime | None, Query(description="Window start")] = None,
    until: Annotated[datetime | None, Query(description="Window end")] = None,
    review_state: Annotated[
        ReviewFilter, Query(description="`accepted` hides proposed Relationships")
    ] = ReviewFilter.INCLUDE_PROPOSED,
) -> GraphOut:
    """The Relationship neighbourhood of an Observation, `depth` hops out, with filters.

    Rejected Relationships are never drawn.
    """
    incident = access.incident
    observations = {
        o.id: o
        for o in session.scalars(
            sa.select(Observation).where(
                Observation.incident_id == incident.id, Observation.deleted_at.is_(None)
            )
        )
    }
    by_code = {o.code: o for o in observations.values()}
    if root not in by_code:
        raise HTTPException(404, "Observation not found")
    live = list(
        session.scalars(
            sa.select(Relationship)
            .where(Relationship.incident_id == incident.id, Relationship.deleted_at.is_(None))
            .order_by(Relationship.code)
        )
    )
    states = dict(
        session.execute(
            sa.select(ClaimReview.claim_id, ClaimReview.state).where(
                ClaimReview.incident_id == incident.id,
                ClaimReview.claim_kind == ReviewKind.RELATIONSHIP,
                ClaimReview.deleted_at.is_(None),
            )
        ).all()
    )
    allowed = (
        {ReviewState.ACCEPTED}
        if review_state is ReviewFilter.ACCEPTED
        else {ReviewState.ACCEPTED, ReviewState.PROPOSED}
    )
    live = [r for r in live if states.get(r.id, ReviewState.ACCEPTED) in allowed]
    available = sorted({r.type for r in live})
    wanted = [
        r
        for r in live
        if (not type or r.type in type)
        and _overlaps(r, since, until)
        and r.source_id in observations
        and r.target_id in observations
    ]
    adjacent: dict[uuid.UUID, set[uuid.UUID]] = defaultdict(set)
    for r in wanted:
        adjacent[r.source_id].add(r.target_id)
        adjacent[r.target_id].add(r.source_id)

    root_id = by_code[root].id
    depths = {root_id: 0}
    frontier = {root_id}
    for hop in range(1, depth + 1):
        frontier = {n for f in frontier for n in adjacent[f]} - depths.keys()
        depths.update(dict.fromkeys(frontier, hop))
    next_hop_adds = len({n for f in frontier for n in adjacent[f]} - depths.keys())
    for code in expand or []:
        if code in by_code and by_code[code].id in depths:
            opened = adjacent[by_code[code].id] - depths.keys()
            depths.update(dict.fromkeys(opened, depths[by_code[code].id] + 1))

    edges = [r for r in wanted if r.source_id in depths and r.target_id in depths]
    people = {
        pid: (name, kind)
        for pid, name, kind in session.execute(
            sa.select(Principal.id, Principal.username, Principal.kind).where(
                Principal.id.in_({r.created_by for r in edges})
            )
        )
    }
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
                depth=depths[i],
                hidden_neighbours=len(adjacent[i] - depths.keys()),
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
        total_observations=len(observations),
        next_hop_adds=next_hop_adds,
        available_types=available,
    )
