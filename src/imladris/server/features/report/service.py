"""The Incident Report, computed on read and never stored; an approval records its hash.
Restricted Evidence appears by code and hash only, for everyone, because a Report is an export.
"""

import hashlib
import json
import uuid
from dataclasses import dataclass

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.auth import Principal
from imladris.server.codes import RecordCode
from imladris.server.features.citations.models import Stance
from imladris.server.features.events.models import Event
from imladris.server.features.events.schemas import DEFAULT_COLUMNS, EventOut, TimelineFilter
from imladris.server.features.events.service import (
    build_timeline,
    exportable_citations,
    skew_label,
)
from imladris.server.features.evidence.models import Evidence, EvidenceNamedMember
from imladris.server.features.findings.support import Graph, NodeKey, evaluate, load_graph
from imladris.server.features.incident_status.models import IncidentStatusChange
from imladris.server.features.incidents.models import Incident, IncidentStatus
from imladris.server.features.report.models import ReportApproval
from imladris.server.features.report.schemas import (
    Excluded,
    ExcludedReason,
    Footnote,
    Refuting,
    ReportCounts,
    ReportEvent,
    ReportFinding,
    ReportOut,
    ReportVersion,
)
from imladris.server.features.review.models import ReviewState

_LEFT_OUT = {
    "proposed": "Left out until a human accepts it.",
    "rejected": "Rejected by a Lead.",
    "refuted": "Refuting Citations outweigh the support.",
}


def restricted_evidence(session: Session, incident: Incident) -> set[uuid.UUID]:
    return set(
        session.scalars(
            sa.select(EvidenceNamedMember.evidence_id).where(
                EvidenceNamedMember.incident_id == incident.id,
                EvidenceNamedMember.deleted_at.is_(None),
            )
        )
    )


@dataclass(frozen=True)
class EvidenceRef:
    code: RecordCode
    title: str
    sha256: str
    restricted: bool


class _Notes:
    """Footnotes numbered by first use; one per Evidence, locator, excerpt and stance."""

    def __init__(self) -> None:
        self.items: dict[tuple[str, str, str, Stance], Footnote] = {}

    def use(
        self,
        evidence: EvidenceRef,
        locator: str,
        excerpt: str,
        stance: Stance,
        claim: str,
    ) -> int:
        key = (evidence.code, locator, excerpt, stance)
        note = self.items.get(key)
        if note is None:
            note = Footnote(
                number=len(self.items) + 1,
                evidence=evidence.code,
                title="" if evidence.restricted else evidence.title,
                locator=locator,
                excerpt=excerpt,
                sha256=evidence.sha256,
                restricted=evidence.restricted,
                supports=[],
                refutes=[],
            )
            self.items[key] = note
        side = note.supports if stance is Stance.SUPPORTS else note.refutes
        if claim not in side:
            side.append(claim)
        return note.number


def _supporting_links(graph: Graph, finding_id: uuid.UUID) -> list[tuple[uuid.UUID, str, str]]:
    """Evidence at the end of the Finding's counted supporting chains, in citation order."""
    seen: set[NodeKey] = set()
    out: list[tuple[uuid.UUID, str, str]] = []

    def walk(key: NodeKey, root: bool) -> None:
        if key in seen or (not root and graph.state(key) is not ReviewState.ACCEPTED):
            return
        seen.add(key)
        for link in graph.links.get(key[1], []):
            if link.stance is not Stance.SUPPORTS:
                continue
            if link.kind == "evidence":
                out.append((link.target, link.locator, link.excerpt))
            else:
                walk((link.kind, link.target), False)

    walk(("finding", finding_id), True)
    return out


def _evidence_meta(
    session: Session, incident: Incident, restricted: set[uuid.UUID]
) -> tuple[dict[uuid.UUID, EvidenceRef], dict[str, EvidenceRef]]:
    by_id: dict[uuid.UUID, EvidenceRef] = {}
    for e in session.execute(
        sa.select(Evidence.id, Evidence.code, Evidence.title, Evidence.sha256).where(
            Evidence.incident_id == incident.id
        )
    ):
        by_id[e.id] = EvidenceRef(RecordCode(e.code), e.title, e.sha256, e.id in restricted)
    return by_id, {m.code: m for m in by_id.values()}


def _event_view(e: EventOut, notes: list[int]) -> ReportEvent:
    return ReportEvent(
        code=e.code,
        time=e.time,
        end_time=e.end_time,
        duration_minutes=(int((e.end_time - e.time).total_seconds() // 60) if e.end_time else None),
        description=e.description,
        hosts=[h.name for h in e.hosts],
        skew=skew_label(e.skew.offset_seconds) if e.skew else None,
        footnotes=notes,
        uncited=e.uncited,
    )


def _version(session: Session, incident: Incident, content_sha256: str) -> ReportVersion:
    latest = session.execute(
        sa.select(ReportApproval, Principal.username)
        .join(Principal, Principal.id == ReportApproval.created_by)
        .where(ReportApproval.incident_id == incident.id, ReportApproval.deleted_at.is_(None))
        .order_by(ReportApproval.version.desc())
        .limit(1)
    ).first()
    if latest is None:
        return ReportVersion(label="draft 1", approved=False, approved_by=None, approved_at=None)
    approval, who = latest
    if approval.content_sha256 == content_sha256:
        return ReportVersion(
            label=f"approved v{approval.version}",
            approved=True,
            approved_by=who,
            approved_at=approval.created_at,
        )
    return ReportVersion(
        label=f"draft {approval.version + 1}", approved=False, approved_by=None, approved_at=None
    )


def _summary(incident: Incident, included: int, excluded: int) -> str:
    noun = "Finding is" if included == 1 else "Findings are"
    text = f"{included} {noun} accepted and supported by Evidence."
    if excluded:
        text += f" {excluded} more left out of this draft; see the report checks."
    return f"{incident.summary.strip()} {text}".strip()


def build_report(session: Session, incident: Incident) -> ReportOut:
    restricted = restricted_evidence(session, incident)
    graph = load_graph(session, incident, restricted)
    evidence_by_id, evidence_by_code = _evidence_meta(session, incident, restricted)
    notes = _Notes()

    findings: list[ReportFinding] = []
    excluded: list[Excluded] = []
    refuting: list[Refuting] = []
    finding_keys = sorted(
        (k for k in graph.codes if k[0] == "finding"), key=graph.codes.__getitem__
    )
    for key in finding_keys:
        code = graph.codes[key]
        state = graph.state(key)
        reason: ExcludedReason | None = None
        detail = ""
        support = evaluate(graph, key[1])
        if state is not ReviewState.ACCEPTED:
            reason = "proposed" if state is ReviewState.PROPOSED else "rejected"
        elif support.refuted:
            reason = "refuted"
        elif not support.supported:
            reason = "unsupported"
            detail = support.problems[0].detail if support.problems else "cites no Evidence"
        if reason:
            excluded.append(Excluded(code=code, reason=reason, detail=detail or _LEFT_OUT[reason]))
            continue
        supporting = [
            notes.use(evidence_by_id[ev], locator, excerpt, Stance.SUPPORTS, code)
            for ev, locator, excerpt in _supporting_links(graph, key[1])
        ]
        refuted_by = [
            notes.use(evidence_by_id[link.target], link.locator, link.excerpt, Stance.REFUTES, code)
            for link in graph.links.get(key[1], [])
            if link.stance is Stance.REFUTES and link.kind == "evidence"
        ]
        if refuted_by:
            refuting.append(Refuting(code=code, count=len(refuted_by), footnotes=refuted_by))
        findings.append(
            ReportFinding(
                code=code,
                statement=graph.labels[key],
                footnotes=list(dict.fromkeys(supporting)),
                refuting=list(dict.fromkeys(refuted_by)),
            )
        )

    timeline = build_timeline(session, incident, TimelineFilter(), DEFAULT_COLUMNS)
    accepted = [
        e for e in timeline.events if e.review_state is ReviewState.ACCEPTED and not e.system
    ]
    for e in timeline.events:
        if e.review_state is not ReviewState.ACCEPTED:
            why: ExcludedReason = (
                "proposed" if e.review_state is ReviewState.PROPOSED else "rejected"
            )
            excluded.append(Excluded(code=e.code, reason=why, detail=_LEFT_OUT[why]))
    ids = {
        code: event_id
        for code, event_id in session.execute(
            sa.select(Event.code, Event.id).where(
                Event.incident_id == incident.id, Event.deleted_at.is_(None)
            )
        )
    }
    cited = exportable_citations(session, incident, [ids[e.code] for e in accepted])
    events: list[ReportEvent] = []
    for e in accepted:
        numbers = [
            notes.use(
                evidence_by_code[c["evidence"]],
                c["locator"],
                c["excerpt"],
                Stance(c["stance"]),
                e.code,
            )
            for c in cited.get(ids[e.code], [])
        ]
        events.append(_event_view(e, list(dict.fromkeys(numbers))))

    footnotes = list(notes.items.values())
    content_sha256 = hashlib.sha256(
        json.dumps(
            {
                "findings": [f.model_dump(mode="json") for f in findings],
                "events": [e.model_dump(mode="json") for e in events],
                "footnotes": [n.model_dump(mode="json") for n in footnotes],
            },
            sort_keys=True,
        ).encode()
    ).hexdigest()
    opened_by = session.scalar(
        sa.select(Principal.username).where(Principal.id == incident.created_by)
    )
    contained_at = session.scalar(
        sa.select(IncidentStatusChange.created_at)
        .where(
            IncidentStatusChange.incident_id == incident.id,
            IncidentStatusChange.to_status == IncidentStatus.CONTAINED,
            IncidentStatusChange.deleted_at.is_(None),
        )
        .order_by(IncidentStatusChange.created_at.desc())
        .limit(1)
    )
    excluded_findings = sum(1 for x in excluded if x.code.startswith("FD-"))
    return ReportOut(
        incident_code=incident.code,
        incident_title=incident.title,
        incident_status=incident.status,
        opened_at=incident.created_at,
        opened_by=opened_by or "",
        contained_at=contained_at,
        summary=_summary(incident, len(findings), excluded_findings),
        version=_version(session, incident, content_sha256),
        findings=findings,
        events=events,
        footnotes=footnotes,
        excluded=excluded,
        refuting=refuting,
        uncited_events=[e.code for e in events if e.uncited],
        counts=ReportCounts(
            findings=len(findings),
            excluded=excluded_findings,
            events=len(events),
            citations=len(footnotes),
        ),
        content_sha256=content_sha256,
    )


def approve_report(session: Session, incident: Incident) -> ReportVersion:
    report = build_report(session, incident)
    if not report.version.approved:
        latest = session.scalar(
            sa.select(sa.func.max(ReportApproval.version)).where(
                ReportApproval.incident_id == incident.id, ReportApproval.deleted_at.is_(None)
            )
        )
        session.add(
            ReportApproval(
                incident_id=incident.id,
                version=(latest or 0) + 1,
                content_sha256=report.content_sha256,
            )
        )
        session.flush()
        report = build_report(session, incident)
    return report.version
