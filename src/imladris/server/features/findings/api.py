import uuid
from collections import defaultdict
from collections.abc import Collection
from datetime import datetime
from enum import StrEnum
from typing import Annotated, Any

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Path, Query
from sqlalchemy.dialects.postgresql import JSONB
from sqlalchemy.orm import Session

from imladris.server.audit import AuditEntry
from imladris.server.auth import DbSession, Principal
from imladris.server.codes import next_code
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.citations.schemas import CitationIn
from imladris.server.features.citations.service import add_citation
from imladris.server.features.events.models import Event
from imladris.server.features.evidence.models import Evidence, EvidenceNamedMember
from imladris.server.features.findings.models import Finding, FindingLink, LinkTarget
from imladris.server.features.findings.schemas import (
    CitedBy,
    FindingCitationIn,
    FindingCitationOut,
    FindingCounts,
    FindingDetail,
    FindingIn,
    FindingList,
    FindingPatch,
    FindingSummary,
    HistoryEntry,
    Problem,
    SupportOut,
    SupportState,
)
from imladris.server.features.findings.support import (
    KIND_OF,
    Graph,
    NodeKey,
    evaluate,
    load_graph,
)
from imladris.server.features.incidents.access import AsAnalyst, AsViewer, IncidentAccess
from imladris.server.features.incidents.counters import incident_counter
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Relationship
from imladris.server.features.observations.schemas import confidence_label
from imladris.server.features.review.models import ReviewState

router = APIRouter(prefix="/incidents/{incident_code}/findings", tags=["findings"])

FindingPath = Annotated[str, Path(pattern=r"^FD-\d+$")]


class SupportFilter(StrEnum):
    ALL = "all"
    SUPPORTED = "supported"
    UNSUPPORTED = "unsupported"
    REFUTED = "refuted"
    CYCLE = "cycle"


@incident_counter("findings")
def _count(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, int]:
    rows = session.execute(
        sa.select(Finding.incident_id, sa.func.count())
        .where(Finding.incident_id.in_(ids), Finding.deleted_at.is_(None))
        .group_by(Finding.incident_id)
    )
    return {incident_id: n for incident_id, n in rows}


def hidden_evidence(session: Session, access: IncidentAccess) -> set[uuid.UUID]:
    """Evidence ids restricted to named members, other than the caller."""
    named: dict[uuid.UUID, set[uuid.UUID]] = defaultdict(set)
    for evidence_id, principal_id in session.execute(
        sa.select(EvidenceNamedMember.evidence_id, EvidenceNamedMember.principal_id).where(
            EvidenceNamedMember.incident_id == access.incident.id,
            EvidenceNamedMember.deleted_at.is_(None),
        )
    ):
        named[evidence_id].add(principal_id)
    return {e for e, who in named.items() if access.principal.id not in who}


def _find(session: Session, incident: Incident, code: str) -> Finding:
    found = session.scalar(
        sa.select(Finding).where(
            Finding.incident_id == incident.id,
            Finding.code == code,
            Finding.deleted_at.is_(None),
        )
    )
    if found is None:
        raise HTTPException(404, "Finding not found")
    return found


def _activity(
    session: Session, incident: Incident, ids: Collection[uuid.UUID]
) -> dict[uuid.UUID, list[tuple[AuditEntry, str, str]]]:
    """Audit entries touching each Finding or its Citations, newest first."""
    snapshot = sa.func.coalesce(AuditEntry.after, AuditEntry.before).cast(JSONB)
    owner = sa.case(
        (AuditEntry.entity_type == "finding", sa.cast(AuditEntry.entity_id, sa.String)),
        (AuditEntry.entity_type == "finding_link", snapshot["finding_id"].astext),
        (AuditEntry.entity_type == "citation", snapshot["claim_id"].astext),
    )
    wanted = {str(i): i for i in ids}
    out: dict[uuid.UUID, list[tuple[AuditEntry, str, str]]] = {i: [] for i in ids}
    rows = session.execute(
        sa.select(AuditEntry, Principal.username, owner)
        .join(Principal, Principal.id == AuditEntry.author_id)
        .where(
            AuditEntry.incident_id == incident.id,
            AuditEntry.entity_type.in_(["finding", "finding_link", "citation"]),
            owner.in_(list(wanted)),
        )
        .order_by(AuditEntry.id.desc())
    )
    for entry, username, fid in rows:
        out[wanted[fid]].append((entry, username, entry.entity_type))
    return out


def _summaries(
    session: Session, access: IncidentAccess, findings: list[Finding], graph: Graph
) -> tuple[list[FindingSummary], dict[uuid.UUID, SupportOut]]:
    authors = {
        pid: (name, kind)
        for pid, name, kind in session.execute(
            sa.select(Principal.id, Principal.username, Principal.kind).where(
                Principal.id.in_({f.created_by for f in findings})
            )
        )
    }
    activity = _activity(session, access.incident, [f.id for f in findings])
    supports = {f.id: evaluate(graph, f.id) for f in findings}
    out = []
    for f in findings:
        s = supports[f.id]
        updated: datetime = activity[f.id][0][0].occurred_at if activity[f.id] else f.created_at
        out.append(
            FindingSummary(
                code=f.code,
                statement=f.statement,
                confidence=f.confidence,
                confidence_label=confidence_label(f.confidence),
                state=s.state,
                supported=s.supported,
                problems=sorted({p.kind for p in s.problems}, key=list(Problem).index),
                why=s.problems[0].detail if s.problems else None,
                created_by=authors[f.created_by][0],
                author_kind=authors[f.created_by][1],
                review_state=graph.state(("finding", f.id)),
                updated_at=updated,
            )
        )
    return out, supports


def _live_findings(session: Session, incident: Incident) -> list[Finding]:
    return list(
        session.scalars(
            sa.select(Finding)
            .where(Finding.incident_id == incident.id, Finding.deleted_at.is_(None))
            .order_by(Finding.code)
        )
    )


def _matches(summary: FindingSummary, which: SupportFilter) -> bool:
    match which:
        case SupportFilter.ALL:
            return True
        case SupportFilter.SUPPORTED:
            return summary.state is SupportState.SUPPORTED
        case SupportFilter.UNSUPPORTED:
            return not summary.supported
        case SupportFilter.REFUTED:
            return summary.state is SupportState.REFUTED
        case SupportFilter.CYCLE:
            return Problem.CYCLE in summary.problems


@router.get("")
def list_findings(
    access: AsViewer,
    session: DbSession,
    support: Annotated[SupportFilter, Query()] = SupportFilter.ALL,
) -> FindingList:
    """Findings in the Incident, newest first, with how well each is supported.

    `support=unsupported` lists the Findings whose chains do not all end in Evidence.
    """
    graph = load_graph(session, access.incident, hidden_evidence(session, access))
    summaries, _ = _summaries(session, access, _live_findings(session, access.incident), graph)
    summaries.sort(key=lambda s: s.updated_at, reverse=True)
    counts = FindingCounts(
        all=len(summaries),
        **{w.value: sum(_matches(s, w) for s in summaries) for w in list(SupportFilter)[1:]},
    )
    return FindingList(items=[s for s in summaries if _matches(s, support)], counts=counts)


def _citations(
    session: Session, finding: Finding, graph: Graph, hidden: set[uuid.UUID]
) -> list[FindingCitationOut]:
    rows: list[FindingCitationOut] = []
    target_authors = {
        pid: (name, kind)
        for pid, name, kind in session.execute(
            sa.select(Principal.id, Principal.username, Principal.kind).where(
                Principal.id.in_(set(graph.authors.values()))
            )
        )
    }
    for c, ev, who, who_kind in session.execute(
        sa.select(Citation, Evidence, Principal.username, Principal.kind)
        .join(Evidence, Evidence.id == Citation.evidence_id)
        .join(Principal, Principal.id == Citation.created_by)
        .where(
            Citation.claim_type == ClaimType.FINDING,
            Citation.claim_id == finding.id,
            Citation.deleted_at.is_(None),
        )
    ):
        restricted = ev.id in hidden
        rows.append(
            FindingCitationOut(
                id=c.id,
                target=ev.code,
                kind="evidence",
                stance=c.stance,
                label="" if restricted else ev.title,
                note="Restricted Evidence" if restricted else ev.filename or "",
                locator="" if restricted else c.locator,
                excerpt="" if restricted else c.excerpt,
                sha256=ev.sha256,
                restricted=restricted,
                cited_by=who,
                cited_at=c.created_at,
                review_state=ReviewState.ACCEPTED,
                author=who,
                author_kind=who_kind,
            )
        )
    for link, who in session.execute(
        sa.select(FindingLink, Principal.username)
        .join(Principal, Principal.id == FindingLink.created_by)
        .where(FindingLink.finding_id == finding.id, FindingLink.deleted_at.is_(None))
    ):
        kind = KIND_OF[link.target_type]
        key: NodeKey = (kind, link.target_id)
        if key not in graph.codes:
            continue
        if kind in ("relationship", "event"):
            cited = [
                graph.codes[("evidence", x.target)]
                for x in graph.links.get(link.target_id, [])
                if x.kind == "evidence" and x.stance.value == "supports"
            ]
            note = f"cites {', '.join(cited)}" if cited else "cites no Evidence"
        else:
            note = f"Finding · {evaluate(graph, link.target_id).state.value}"
        rows.append(
            FindingCitationOut(
                id=link.id,
                target=graph.codes[key],
                kind=kind,
                stance=link.stance,
                label=graph.labels[key],
                note=note,
                locator=link.locator,
                excerpt=link.excerpt,
                sha256=None,
                restricted=False,
                cited_by=who,
                cited_at=link.created_at,
                review_state=graph.state(key),
                author=target_authors[graph.authors[key]][0],
                author_kind=target_authors[graph.authors[key]][1],
            )
        )
    rows.sort(key=lambda r: (r.cited_at, str(r.id)))
    return rows


def _detail(session: Session, access: IncidentAccess, finding: Finding) -> FindingDetail:
    hidden = hidden_evidence(session, access)
    graph = load_graph(session, access.incident, hidden)
    [summary], supports = _summaries(session, access, [finding], graph)
    cited_by = [
        CitedBy(
            code=graph.codes[("finding", fl.finding_id)],
            statement=graph.labels[("finding", fl.finding_id)],
            stance=fl.stance,
        )
        for fl in session.scalars(
            sa.select(FindingLink)
            .where(
                FindingLink.target_type == LinkTarget.FINDING,
                FindingLink.target_id == finding.id,
                FindingLink.deleted_at.is_(None),
            )
            .order_by(FindingLink.created_at)
        )
        if ("finding", fl.finding_id) in graph.codes
    ]
    history = [
        HistoryEntry(
            occurred_at=e.occurred_at,
            author=who,
            action=e.action,
            entity="Finding" if kind == "finding" else "Citation",
        )
        for e, who, kind in _activity(session, access.incident, [finding.id])[finding.id]
    ]
    return FindingDetail(
        **summary.model_dump(),
        narrative=finding.narrative,
        citations=_citations(session, finding, graph, hidden),
        cited_by=cited_by,
        history=history,
        support=supports[finding.id],
    )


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
            raise HTTPException(422, f"{finding.code} cannot cite itself")
    if target_id is None:
        raise HTTPException(422, f"{body.target} is not in this Incident")
    if session.scalar(
        sa.select(FindingLink.id).where(
            FindingLink.finding_id == finding.id,
            FindingLink.target_type == target_type,
            FindingLink.target_id == target_id,
            FindingLink.deleted_at.is_(None),
        )
    ):
        raise HTTPException(409, f"{finding.code} already cites {body.target}")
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


@router.post("", status_code=201)
def create_finding(body: FindingIn, access: AsAnalyst, session: DbSession) -> FindingDetail:
    """State a Finding, optionally citing Evidence, Relationships, Events and other Findings."""
    finding = record_finding(session, access.incident, body)
    session.commit()
    return _detail(session, access, finding)


@router.get("/{finding_code}")
def get_finding(finding_code: FindingPath, access: AsViewer, session: DbSession) -> FindingDetail:
    """A Finding with its Citations, support chain, the Findings citing it and its history."""
    return _detail(session, access, _find(session, access.incident, finding_code))


@router.patch("/{finding_code}")
def edit_finding(
    finding_code: FindingPath, body: FindingPatch, access: AsAnalyst, session: DbSession
) -> FindingDetail:
    """Change the statement, narrative or Confidence; send `confidence: null` to clear it."""
    finding = _find(session, access.incident, finding_code)
    changes = body.model_dump(exclude_unset=True)
    if changes.get("statement", "") is None:
        raise HTTPException(422, "A Finding needs a statement")
    for name, value in changes.items():
        if name == "narrative" and value is None:
            value = ""
        setattr(finding, name, value)
    session.commit()
    return _detail(session, access, finding)


@router.delete("/{finding_code}", status_code=204)
def delete_finding(finding_code: FindingPath, access: AsAnalyst, session: DbSession) -> None:
    """Remove a Finding recorded in error; it stays in the audit log.

    Refused while another Finding cites it.
    """
    finding = _find(session, access.incident, finding_code)
    citing = list(
        session.scalars(
            sa.select(Finding.code)
            .join(FindingLink, FindingLink.finding_id == Finding.id)
            .where(
                FindingLink.target_type == LinkTarget.FINDING,
                FindingLink.target_id == finding.id,
                FindingLink.deleted_at.is_(None),
                Finding.deleted_at.is_(None),
            )
            .order_by(Finding.code)
        )
    )
    if citing:
        raise HTTPException(409, f"Cited by {', '.join(citing)}; remove those Citations first")
    finding.soft_delete()
    owned: list[Any] = [
        *session.scalars(
            sa.select(FindingLink).where(
                FindingLink.finding_id == finding.id, FindingLink.deleted_at.is_(None)
            )
        ),
        *session.scalars(
            sa.select(Citation).where(
                Citation.claim_type == ClaimType.FINDING,
                Citation.claim_id == finding.id,
                Citation.deleted_at.is_(None),
            )
        ),
    ]
    for item in owned:
        item.soft_delete()
    session.commit()


@router.post("/{finding_code}/citations", status_code=201)
def cite_for_finding(
    finding_code: FindingPath, body: FindingCitationIn, access: AsAnalyst, session: DbSession
) -> FindingCitationOut:
    """Cite Evidence (EV-), a Relationship (RL-), an Event (EVT-) or a Finding (FD-)."""
    finding = _find(session, access.incident, finding_code)
    citation_id = cite_target(session, access.incident, finding, body)
    session.commit()
    detail = _detail(session, access, finding)
    return next(c for c in detail.citations if c.id == citation_id)


@router.delete("/{finding_code}/citations/{citation_id}", status_code=204)
def uncite_for_finding(
    finding_code: FindingPath, citation_id: uuid.UUID, access: AsAnalyst, session: DbSession
) -> None:
    """Withdraw a Citation added in error; it stays in the audit log."""
    finding = _find(session, access.incident, finding_code)
    link = session.scalar(
        sa.select(FindingLink).where(
            FindingLink.id == citation_id,
            FindingLink.finding_id == finding.id,
            FindingLink.deleted_at.is_(None),
        )
    ) or session.scalar(
        sa.select(Citation).where(
            Citation.id == citation_id,
            Citation.claim_type == ClaimType.FINDING,
            Citation.claim_id == finding.id,
            Citation.deleted_at.is_(None),
        )
    )
    if link is None:
        raise HTTPException(404, "Citation not found")
    link.soft_delete()
    session.commit()
