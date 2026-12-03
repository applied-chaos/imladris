"""The Incident as an Import Bundle (ADR 0005). Only accepted claims travel, since a bundle cannot
carry Review State; imladris-written Status Events are left out. Evidence is cited by code, so the
target Incident needs the same Evidence uploaded first. Clock Skew, Reference Data links,
Observation Citations and Merge history have no bundle record type."""

import json
import uuid
from typing import Any

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.features.events.models import Event
from imladris.server.features.events.service import event_views
from imladris.server.features.findings.models import Finding
from imladris.server.features.findings.support import Graph, Link, NodeKey, load_graph
from imladris.server.features.imports.bundle import BUNDLE_VERSION, BundleIn
from imladris.server.features.incident_status.models import IncidentStatusChange
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import live_observations
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.report.service import restricted_evidence
from imladris.server.features.review.models import ReviewState
from imladris.server.features.verdicts.models import Verdict

_OBSERVATION_REFS = ("host", "target")


def _cites(graph: Graph, claim_id: uuid.UUID) -> list[dict[str, Any]]:
    return [
        {
            "evidence": graph.codes[("evidence", link.target)],
            "stance": link.stance.value,
            "locator": link.locator,
            "excerpt": link.excerpt,
        }
        for link in graph.links.get(claim_id, [])
        if link.kind == "evidence"
    ]


def _accepted(graph: Graph, kind: str, claim_id: uuid.UUID) -> bool:
    key: NodeKey = (kind, claim_id)  # type: ignore[assignment]
    return graph.state(key) is ReviewState.ACCEPTED


def build_bundle(session: Session, incident: Incident) -> BundleIn:
    graph = load_graph(session, incident, restricted_evidence(session, incident))
    records: list[dict[str, Any]] = []

    observations = session.scalars(
        sa.select(Observation).where(*live_observations(incident)).order_by(Observation.code)
    ).all()
    local = {o.id: f"obs:{o.code}" for o in observations}
    by_code = {o.code: f"obs:{o.code}" for o in observations}
    for o in observations:
        data = {"kind": o.kind, **o.attributes}
        for key in _OBSERVATION_REFS:
            if isinstance(data.get(key), str):
                data[key] = by_code.get(data[key], data[key])
        records.append({"type": "observation", "id": local[o.id], "data": data})

    relationships: dict[uuid.UUID, str] = {}
    for r in session.execute(
        sa.select(Relationship)
        .where(Relationship.incident_id == incident.id, Relationship.deleted_at.is_(None))
        .order_by(Relationship.code)
    ).scalars():
        if r.source_id in local and r.target_id in local and _accepted(graph, "relationship", r.id):
            relationships[r.id] = f"rel:{r.code}"
            records.append(
                {
                    "type": "relationship",
                    "id": relationships[r.id],
                    "relationship_type": r.type,
                    "source": local[r.source_id],
                    "target": local[r.target_id],
                    "start_time": r.start_time,
                    "stop_time": r.stop_time,
                    "confidence": r.confidence,
                    "description": r.description,
                    "citations": _cites(graph, r.id),
                }
            )

    system = set(
        session.scalars(
            sa.select(IncidentStatusChange.event_id).where(
                IncidentStatusChange.incident_id == incident.id,
                IncidentStatusChange.deleted_at.is_(None),
            )
        )
    )
    events = [
        e
        for e in session.scalars(
            sa.select(Event)
            .where(Event.incident_id == incident.id, Event.deleted_at.is_(None))
            .order_by(Event.code)
        )
        if e.id not in system and _accepted(graph, "event", e.id)
    ]
    event_ids: dict[uuid.UUID, str] = {}
    for e, view in zip(
        events, event_views(session, incident, events) if events else [], strict=True
    ):
        event_ids[e.id] = f"evt:{e.code}"
        records.append(
            {
                "type": "event",
                "id": event_ids[e.id],
                "kind": e.kind.value,
                "description": e.description,
                "time": e.starts_at,
                "end_time": e.ends_at,
                "precision": e.precision.value,
                "original_timestamp": e.original_timestamp,
                "source_zone": e.source_zone,
                "observations": [by_code[o.code] for o in view.observations if o.code in by_code],
                "attack_patterns": view.attack_patterns,
                "citations": _cites(graph, e.id),
            }
        )

    for v in session.scalars(
        sa.select(Verdict)
        .where(Verdict.incident_id == incident.id, Verdict.deleted_at.is_(None))
        .order_by(Verdict.code)
    ):
        if v.observation_id in local and _accepted(graph, "verdict", v.id):
            records.append(
                {
                    "type": "verdict",
                    "id": f"vd:{v.code}",
                    "observation": local[v.observation_id],
                    "verdict": v.verdict.value,
                    "confidence": v.confidence,
                    "citations": _cites(graph, v.id),
                }
            )

    findings = [
        f
        for f in session.scalars(
            sa.select(Finding)
            .where(Finding.incident_id == incident.id, Finding.deleted_at.is_(None))
            .order_by(Finding.code)
        )
        if _accepted(graph, "finding", f.id)
    ]
    finding_ids = {f.id: f"fd:{f.code}" for f in findings}
    claim_ids = {**relationships, **event_ids, **finding_ids}

    def finding_cite(link: Link) -> dict[str, Any] | None:
        if link.kind == "evidence":
            ref = graph.codes[("evidence", link.target)]
        elif link.target in claim_ids:
            ref = claim_ids[link.target]
        else:
            return None
        return {
            "target": ref,
            "stance": link.stance.value,
            "locator": link.locator,
            "excerpt": link.excerpt,
        }

    for f in findings:
        cites = [c for link in graph.links.get(f.id, []) if (c := finding_cite(link))]
        records.append(
            {
                "type": "finding",
                "id": finding_ids[f.id],
                "statement": f.statement,
                "narrative": f.narrative,
                "confidence": f.confidence,
                "citations": cites,
            }
        )

    return BundleIn.model_validate(
        {
            "bundle_version": BUNDLE_VERSION,
            "source": f"imladris export of {incident.code}",
            "records": records,
        }
    )


def render_bundle(bundle: BundleIn) -> bytes:
    return json.dumps(bundle.model_dump(mode="json"), indent=2).encode()
