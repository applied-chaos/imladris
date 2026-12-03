import uuid
from collections import Counter
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, Depends, HTTPException, Query, status
from sqlalchemy.orm import Session

from imladris.server.auth import AgentToken, DbSession, Principal, PrincipalKind
from imladris.server.features.evidence.access import hidden_from
from imladris.server.features.findings.schemas import SupportState
from imladris.server.features.findings.support import (
    Graph,
    evaluate_claim,
    load_graph,
    reliant_findings,
)
from imladris.server.features.imports.service import import_codes
from imladris.server.features.incidents.access import AsAnalyst, AsViewer, IncidentAccess
from imladris.server.features.observations.schemas import confidence_label
from imladris.server.features.review import service
from imladris.server.features.review.kinds import REVIEWABLE, Claim, load_claims
from imladris.server.features.review.models import ReviewKind, ReviewState
from imladris.server.features.review.schemas import (
    AgentCount,
    BulkAcceptIn,
    ClaimCitation,
    ClaimCode,
    ClaimDetail,
    ClaimOut,
    ImportCount,
    QueueOut,
    ReliantFinding,
    ReviewIn,
)
from imladris.server.features.review.states import reviews, state_of

router = APIRouter(prefix="/incidents/{incident_code}/review", tags=["review"])


def as_reviewer(access: AsAnalyst) -> IncidentAccess:
    if access.principal.kind is PrincipalKind.AGENT:
        raise HTTPException(status.HTTP_403_FORBIDDEN, "Agents cannot review")
    return access


AsReviewer = Annotated[IncidentAccess, Depends(as_reviewer)]


def _authors(session: Session, ids: set[uuid.UUID]) -> dict[uuid.UUID, tuple[str, PrincipalKind]]:
    return {
        pid: (name, kind)
        for pid, name, kind in session.execute(
            sa.select(Principal.id, Principal.username, Principal.kind).where(Principal.id.in_(ids))
        )
    }


def _out(
    claim: Claim,
    graph: Graph,
    state: ReviewState,
    authors: dict[uuid.UUID, tuple[str, PrincipalKind]],
    imports: dict[tuple[str, uuid.UUID], str],
) -> ClaimOut:
    support = evaluate_claim(graph, claim.key) if REVIEWABLE[claim.kind].needs_support else None
    name, kind = authors[claim.author_id]
    return ClaimOut(
        code=claim.code,
        kind=claim.kind,
        claim=graph.labels.get(claim.key, claim.text),
        author=name,
        author_kind=kind,
        review_state=state,
        support=support.state if support else None,
        counted_links=support.counted_links if support else 0,
        confidence=claim.confidence,
        confidence_label=confidence_label(claim.confidence),
        proposed_at=claim.created_at,
        import_code=imports.get(claim.key),
    )


def _all_claims(session: Session, access: IncidentAccess) -> list[Claim]:
    return load_claims(session, access.incident)


def _require_supported(session: Session, access: IncidentAccess, claims: list[Claim]) -> None:
    graph = load_graph(session, access.incident, hidden_from(session, access))
    weak = [
        c.code
        for c in claims
        if REVIEWABLE[c.kind].needs_support
        and evaluate_claim(graph, c.key).state is not SupportState.SUPPORTED
    ]
    if weak:
        raise HTTPException(
            status.HTTP_409_CONFLICT,
            f"{', '.join(weak)} not Supported. Add a Citation or leave them out.",
        )


@router.get("")
def review_queue(
    access: AsViewer,
    session: DbSession,
    kind: Annotated[ReviewKind | None, Query()] = None,
    agent: Annotated[str | None, Query()] = None,
    import_code: Annotated[
        str | None,
        Query(
            alias="import",
            pattern=r"^(IM-\d+|none)$",
            description="An Import code, or `none` for claims no Import created",
        ),
    ] = None,
) -> QueueOut:
    """Proposed claims awaiting review, newest first. Counts ignore the filters."""
    found = reviews(session, access.incident)
    claims = [
        c
        for c in _all_claims(session, access)
        if state_of(found, c.kind, c.id) is ReviewState.PROPOSED
    ]
    authors = _authors(session, {c.author_id for c in claims})
    graph = load_graph(session, access.incident, hidden_from(session, access))
    per_kind = Counter(c.kind for c in claims)
    per_agent = Counter(authors[c.author_id][0] for c in claims)
    imports = import_codes(session, access.incident)
    per_import = Counter(imports.get(c.key) for c in claims)
    shown = [
        c
        for c in claims
        if (kind is None or c.kind is kind)
        and (agent is None or authors[c.author_id][0] == agent)
        and (import_code is None or imports.get(c.key, "none") == import_code)
    ]
    shown.sort(key=lambda c: (c.created_at, c.code), reverse=True)
    return QueueOut(
        items=[_out(c, graph, ReviewState.PROPOSED, authors, imports) for c in shown],
        counts={"all": len(claims), **{k.value: per_kind[k] for k in REVIEWABLE}},
        agents=[AgentCount(name=n, count=c) for n, c in sorted(per_agent.items())],
        imports=[
            ImportCount(code=n, count=c)
            for n, c in sorted(per_import.items(), key=lambda x: x[0] or "")
            if n
        ],
        without_import=per_import[None],
    )


def _claim(session: Session, access: IncidentAccess, code: str) -> Claim:
    found = load_claims(session, access.incident, code)
    if not found:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Claim not found")
    return found[0]


def _detail(session: Session, access: IncidentAccess, claim: Claim) -> ClaimDetail:
    graph = load_graph(session, access.incident, hidden_from(session, access))
    found = reviews(session, access.incident)
    review = found.get((claim.kind, claim.id))
    reviewer = (
        session.scalar(sa.select(Principal.username).where(Principal.id == review.reviewed_by))
        if review and review.reviewed_by
        else None
    )
    key = claim.key
    authors = _authors(session, {claim.author_id})
    out = _out(
        claim,
        graph,
        state_of(found, claim.kind, claim.id),
        authors,
        import_codes(session, access.incident),
    )
    support = evaluate_claim(graph, key) if REVIEWABLE[claim.kind].needs_support else None
    issuer = (
        session.scalar(
            sa.select(Principal.username)
            .join(AgentToken, AgentToken.created_by == Principal.id)
            .where(AgentToken.principal_id == claim.author_id)
            .order_by(AgentToken.created_at.desc())
            .limit(1)
        )
        if out.author_kind is PrincipalKind.AGENT
        else None
    )
    return ClaimDetail(
        **out.model_dump(),
        author_issuer=issuer,
        reviewed_by=reviewer,
        reviewed_at=review.reviewed_at if review else None,
        reason=review.reason if review else "",
        citations=[
            ClaimCitation(
                code=graph.codes[(link.kind, link.target)],
                kind=link.kind,
                stance=link.stance,
                label=graph.labels.get((link.kind, link.target), ""),
                locator=link.locator,
                excerpt=link.excerpt,
            )
            for link in graph.links.get(claim.id, [])
        ],
        support_detail=support,
        relied_on_by=[
            ReliantFinding(code=graph.codes[("finding", i)], statement=graph.labels[("finding", i)])
            for i in reliant_findings(graph, key)
        ],
    )


@router.get("/{code}")
def get_claim(code: ClaimCode, access: AsViewer, session: DbSession) -> ClaimDetail:
    """A claim with its Citations, support chain and the Findings that rely on it."""
    return _detail(session, access, _claim(session, access, code))


@router.post("/{code}/accept")
def accept_claim(
    code: ClaimCode, body: ReviewIn, access: AsReviewer, session: DbSession
) -> ClaimDetail:
    """Accept a proposed claim, or reverse a rejection. Agents cannot review.

    Refused with 409 if the claim is not Supported, as for bulk accept."""
    claim = _claim(session, access, code)
    if (
        state_of(reviews(session, access.incident), claim.kind, claim.id)
        is not ReviewState.ACCEPTED
    ):
        _require_supported(session, access, [claim])
    service.set_state(
        session,
        access.incident,
        claim.kind,
        claim.id,
        ReviewState.ACCEPTED,
        access.principal,
        body.reason.strip(),
    )
    session.commit()
    return _detail(session, access, claim)


@router.post("/{code}/reject")
def reject_claim(
    code: ClaimCode, body: ReviewIn, access: AsReviewer, session: DbSession
) -> ClaimDetail:
    """Reject a claim with a reason; Findings relying on it become Unsupported."""
    reason = body.reason.strip()
    if not reason:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, "A reason is required to reject a claim"
        )
    claim = _claim(session, access, code)
    service.set_state(
        session,
        access.incident,
        claim.kind,
        claim.id,
        ReviewState.REJECTED,
        access.principal,
        reason,
    )
    session.commit()
    return _detail(session, access, claim)


@router.post("/accept")
def accept_claims(body: BulkAcceptIn, access: AsReviewer, session: DbSession) -> list[ClaimOut]:
    """Accept several claims at once; refused, changing nothing, if any is Unsupported."""
    codes = list(dict.fromkeys(body.codes))
    claims = [_claim(session, access, c) for c in codes]
    _require_supported(session, access, claims)
    for c in claims:
        service.set_state(
            session, access.incident, c.kind, c.id, ReviewState.ACCEPTED, access.principal, ""
        )
    session.commit()
    graph = load_graph(session, access.incident, hidden_from(session, access))
    found = reviews(session, access.incident)
    authors = _authors(session, {c.author_id for c in claims})
    imports = import_codes(session, access.incident)
    return [_out(c, graph, state_of(found, c.kind, c.id), authors, imports) for c in claims]
