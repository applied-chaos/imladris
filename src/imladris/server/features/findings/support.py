"""Support: is every chain of a Finding's supporting Citations ending in Evidence?

Refuting Citations never break support; a rejected link does; a proposed link is shown but not
counted. The claim being judged counts as accepted whatever its own Review State, so a proposed
claim can be reviewed on the strength of its chain. Review State comes from `REVIEW_STATE_SOURCES`
(the review feature registers one); with none registered every claim counts as accepted.
"""

import uuid
from collections.abc import Callable
from dataclasses import dataclass, field

import sqlalchemy as sa
from sqlalchemy.orm import Session, aliased

from imladris.server.features.citations.models import Citation, ClaimType, Stance
from imladris.server.features.events.models import Event
from imladris.server.features.evidence.models import Evidence
from imladris.server.features.findings.models import Finding, FindingLink, LinkTarget
from imladris.server.features.findings.schemas import (
    Kind,
    Problem,
    Refutation,
    SupportNode,
    SupportOut,
    SupportProblem,
    SupportState,
)
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.reference_data.models import ReferenceItem, ReferenceLink
from imladris.server.features.review.models import ReviewState
from imladris.server.features.verdicts.models import Verdict

KIND_OF: dict[LinkTarget, Kind] = {
    LinkTarget.RELATIONSHIP: "relationship",
    LinkTarget.FINDING: "finding",
    LinkTarget.EVENT: "event",
}

NodeKey = tuple[Kind, uuid.UUID]
ReviewStateSource = Callable[[Session, Incident], dict[NodeKey, ReviewState]]
REVIEW_STATE_SOURCES: list[ReviewStateSource] = []
ReviewerSource = Callable[[Session, Incident], dict[NodeKey, str]]
REJECTER_SOURCES: list[ReviewerSource] = []


@dataclass(frozen=True)
class Link:
    kind: Kind
    target: uuid.UUID
    stance: Stance
    locator: str = ""
    excerpt: str = ""


@dataclass
class Graph:
    """Everything support needs for one Incident, with no database in sight."""

    codes: dict[NodeKey, str]
    labels: dict[NodeKey, str]
    links: dict[uuid.UUID, list[Link]]  # Finding, Relationship or Event id -> its Citations
    states: dict[NodeKey, ReviewState] = field(default_factory=dict)
    rejecters: dict[NodeKey, str] = field(default_factory=dict)  # claim -> who rejected it
    authors: dict[NodeKey, uuid.UUID] = field(default_factory=dict)  # claim -> Author principal

    def state(self, key: NodeKey) -> ReviewState:
        return self.states.get(key, ReviewState.ACCEPTED)


@dataclass
class _Node:
    key: NodeKey
    counted: bool
    ok: bool
    end: Problem | str | None
    children: list["_Node"]


def _walk(graph: Graph, key: NodeKey, stack: tuple[uuid.UUID, ...], root: bool = False) -> _Node:
    kind, ident = key
    if kind == "evidence":
        return _Node(key, True, True, "evidence", [])
    state = ReviewState.ACCEPTED if root else graph.state(key)
    if state is ReviewState.REJECTED:
        return _Node(key, True, False, Problem.REJECTED, [])
    if state is ReviewState.PROPOSED:
        return _Node(key, False, False, Problem.PROPOSED, [])
    if ident in stack:
        return _Node(key, True, False, Problem.CYCLE, [])
    children = [
        _walk(graph, (link.kind, link.target), (*stack, ident))
        for link in graph.links.get(ident, [])
        if link.stance is Stance.SUPPORTS
    ]
    counted = [c for c in children if c.counted]
    if not counted:
        return _Node(key, True, False, Problem.NO_EVIDENCE, children)
    return _Node(key, True, all(c.ok for c in counted), None, children)


def _describe(graph: Graph, path: list[NodeKey], kind: Problem) -> str:
    code = graph.codes[path[-1]]
    if kind is Problem.CYCLE:
        return f"cycle: {' → '.join(graph.codes[k] for k in path)}"
    if kind is Problem.REJECTED:
        by = graph.rejecters.get(path[-1])
        return f"rejected link: {code} rejected by {by}" if by else f"rejected link: {code}"
    if kind is Problem.PROPOSED:
        return f"proposed link: {code}, not counted until accepted"
    if path[-1][0] == "finding" and not graph.links.get(path[-1][1]):
        return f"no Evidence: {code} cites nothing"
    return f"no Evidence: {code} cites none that supports it"


def _problems(
    graph: Graph, node: _Node, path: list[NodeKey], root_ok: bool
) -> list[SupportProblem]:
    path = [*path, node.key]
    if node.end == "evidence" or (node.end is None and not node.children):
        return []
    out: list[SupportProblem] = []
    if isinstance(node.end, Problem):
        if node.end is Problem.PROPOSED and root_ok:
            return []
        out.append(
            SupportProblem(
                kind=node.end,
                path=[graph.codes[k] for k in path],
                detail=_describe(graph, path, node.end),
            )
        )
    for child in node.children:
        out.extend(_problems(graph, child, path, root_ok))
    return out


def _tree(graph: Graph, node: _Node) -> SupportNode:
    end = node.end if node.end is None or node.end == "evidence" else Problem(node.end)
    return SupportNode(
        code=graph.codes[node.key],
        kind=node.key[0],
        label=graph.labels.get(node.key, ""),
        counted=node.counted,
        end=end,
        children=[_tree(graph, c) for c in node.children],
    )


def evaluate(graph: Graph, finding_id: uuid.UUID) -> SupportOut:
    return evaluate_claim(graph, ("finding", finding_id))


def reliant_findings(graph: Graph, key: NodeKey) -> list[uuid.UUID]:
    """Findings whose supporting chains pass through `key`, directly or not."""
    claim_id = key[1]
    reliant: set[uuid.UUID] = set()
    frontier = {claim_id}
    while frontier:
        found = {
            holder
            for holder, links in graph.links.items()
            for link in links
            if link.target in frontier and link.stance is Stance.SUPPORTS
        }
        frontier = found - reliant - {claim_id}
        reliant |= found
    return [i for (kind, i) in graph.codes if kind == "finding" and i in reliant]


def evaluate_claim(graph: Graph, root_key: NodeKey) -> SupportOut:
    claim_id = root_key[1]
    root = _walk(graph, root_key, (), root=True)
    counted_links = sum(1 for c in root.children if c.counted)
    refuted_by = [
        Refutation(
            code=graph.codes[(link.kind, link.target)],
            kind=link.kind,
            label=graph.labels.get((link.kind, link.target), ""),
        )
        for link in graph.links.get(claim_id, [])
        if link.stance is Stance.REFUTES
    ]
    refuted = bool(refuted_by) and len(refuted_by) >= counted_links
    problems = _problems(graph, root, [], root.ok)
    state = (
        SupportState.REFUTED
        if refuted
        else SupportState.SUPPORTED
        if root.ok
        else SupportState.UNSUPPORTED
    )
    return SupportOut(
        state=state,
        supported=root.ok,
        refuted=refuted,
        counted_links=counted_links,
        problems=problems,
        refuted_by=refuted_by,
        tree=_tree(graph, root),
    )


def load_graph(session: Session, incident: Incident, hidden_evidence: set[uuid.UUID]) -> Graph:
    """The Incident's support graph; Evidence the caller may not see is labelled by code only."""
    codes: dict[NodeKey, str] = {}
    labels: dict[NodeKey, str] = {}
    links: dict[uuid.UUID, list[Link]] = {}
    authors: dict[NodeKey, uuid.UUID] = {}

    for f in session.scalars(
        sa.select(Finding).where(Finding.incident_id == incident.id, Finding.deleted_at.is_(None))
    ):
        codes[("finding", f.id)] = f.code
        labels[("finding", f.id)] = f.statement
        authors[("finding", f.id)] = f.created_by
    target = aliased(Observation)
    for r, src, tgt in session.execute(
        sa.select(Relationship, Observation.name, target.name)
        .join(Observation, Observation.id == Relationship.source_id)
        .join(target, target.id == Relationship.target_id)
        .where(Relationship.incident_id == incident.id, Relationship.deleted_at.is_(None))
    ):
        codes[("relationship", r.id)] = r.code
        labels[("relationship", r.id)] = f"{src} {r.type} {tgt}"
        authors[("relationship", r.id)] = r.created_by
    for ev in session.scalars(
        sa.select(Event).where(Event.incident_id == incident.id, Event.deleted_at.is_(None))
    ):
        codes[("event", ev.id)] = ev.code
        labels[("event", ev.id)] = ev.description
        authors[("event", ev.id)] = ev.created_by
    for v, name in session.execute(
        sa.select(Verdict, Observation.name)
        .join(Observation, Observation.id == Verdict.observation_id)
        .where(Verdict.incident_id == incident.id, Verdict.deleted_at.is_(None))
    ):
        codes[("verdict", v.id)] = v.code
        labels[("verdict", v.id)] = f"{name} is {v.verdict}"
        authors[("verdict", v.id)] = v.created_by
    for link, ref_name in session.execute(
        sa.select(ReferenceLink, ReferenceItem.name)
        .join(ReferenceItem, ReferenceItem.id == ReferenceLink.reference_id)
        .where(ReferenceLink.incident_id == incident.id, ReferenceLink.deleted_at.is_(None))
    ):
        codes[("reference_link", link.id)] = link.code
        labels[("reference_link", link.id)] = f"{link.type} {ref_name}"
        authors[("reference_link", link.id)] = link.created_by
    for e in session.execute(
        sa.select(Evidence.id, Evidence.code, Evidence.title).where(
            Evidence.incident_id == incident.id, Evidence.deleted_at.is_(None)
        )
    ):
        codes[("evidence", e.id)] = e.code
        labels[("evidence", e.id)] = "" if e.id in hidden_evidence else e.title

    for c in session.scalars(
        sa.select(Citation).where(
            Citation.incident_id == incident.id,
            Citation.claim_type.in_(
                [
                    ClaimType.FINDING,
                    ClaimType.RELATIONSHIP,
                    ClaimType.EVENT,
                    ClaimType.VERDICT,
                    ClaimType.REFERENCE_LINK,
                ]
            ),
            Citation.deleted_at.is_(None),
        )
    ):
        if ("evidence", c.evidence_id) in codes:
            hidden = c.evidence_id in hidden_evidence
            links.setdefault(c.claim_id, []).append(
                Link(
                    "evidence",
                    c.evidence_id,
                    c.stance,
                    "" if hidden else c.locator,
                    "" if hidden else c.excerpt,
                )
            )
    for fl in session.scalars(
        sa.select(FindingLink).where(
            FindingLink.incident_id == incident.id, FindingLink.deleted_at.is_(None)
        )
    ):
        kind = KIND_OF[fl.target_type]
        if (kind, fl.target_id) in codes:
            links.setdefault(fl.finding_id, []).append(
                Link(kind, fl.target_id, fl.stance, fl.locator, fl.excerpt)
            )

    states: dict[NodeKey, ReviewState] = {}
    for source in REVIEW_STATE_SOURCES:
        states.update(source(session, incident))
    rejecters: dict[NodeKey, str] = {}
    for rejecter_source in REJECTER_SOURCES:
        rejecters.update(rejecter_source(session, incident))
    return Graph(codes, labels, links, states, rejecters, authors)
