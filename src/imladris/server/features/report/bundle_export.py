"""The Incident as an Import Bundle (ADR 0005): every live record with its Review State and
Citations naming Evidence by code and SHA-256. Evidence bytes and Merge history are not exported."""

import json
import uuid
from collections import defaultdict
from typing import Any

import sqlalchemy as sa
from sqlalchemy.orm import InstrumentedAttribute, Session
from sqlalchemy.sql.elements import ColumnElement

from imladris.server.audit import Record
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.events.models import ClockSkew, Event
from imladris.server.features.events.service import event_views
from imladris.server.features.evidence.access import restricted_ids
from imladris.server.features.evidence.models import Evidence
from imladris.server.features.findings.models import Finding
from imladris.server.features.findings.schemas import Kind as NodeKind
from imladris.server.features.findings.support import Graph, Link, load_graph
from imladris.server.features.imports.bundle import BUNDLE_VERSION, OBSERVATION_REFERENCES, BundleIn
from imladris.server.features.incident_status.models import IncidentStatusChange
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.lookup import live_observations
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.reference_data.models import ReferenceItem, ReferenceLink, SourceType
from imladris.server.features.verdicts.models import Verdict

type Cites = dict[tuple[ClaimType, uuid.UUID], list[dict[str, Any]]]


def _rows[M: Record](
    session: Session, model: type[M], *where: ColumnElement[bool], order: InstrumentedAttribute[Any]
) -> list[M]:
    return list(
        session.scalars(sa.select(model).where(*where, model.deleted_at.is_(None)).order_by(order))
    )


def _citations(session: Session, incident: Incident, hidden: set[uuid.UUID]) -> Cites:
    """Live Citations by claim, naming Evidence by code and hash; hidden Evidence loses its text."""
    found: Cites = defaultdict(list)
    for c, code, sha256 in session.execute(
        sa.select(Citation, Evidence.code, Evidence.sha256)
        .join(Evidence, Evidence.id == Citation.evidence_id)
        .where(
            Citation.incident_id == incident.id,
            Citation.deleted_at.is_(None),
            Evidence.deleted_at.is_(None),
        )
        .order_by(Citation.created_at, Citation.id)
    ):
        concealed = c.evidence_id in hidden
        found[(c.claim_type, c.claim_id)].append(
            {
                "evidence": code,
                "sha256": sha256,
                "stance": c.stance.value,
                "locator": "" if concealed else c.locator,
                "excerpt": "" if concealed else c.excerpt,
            }
        )
    return found


def _state(graph: Graph, kind: NodeKind, claim_id: uuid.UUID) -> str:
    return graph.state((kind, claim_id)).value


def build_bundle(session: Session, incident: Incident) -> BundleIn:
    graph = load_graph(session, incident, restricted_ids(session, incident.id))
    cites = _citations(session, incident, restricted_ids(session, incident.id))
    records: list[dict[str, Any]] = []
    mine = Relationship.incident_id == incident.id

    observations = session.scalars(
        sa.select(Observation).where(*live_observations(incident)).order_by(Observation.code)
    ).all()
    local = {o.id: f"obs:{o.code}" for o in observations}
    by_code = {o.code: f"obs:{o.code}" for o in observations}
    for o in observations:
        data = {"kind": o.kind, **o.attributes}
        for key in OBSERVATION_REFERENCES:
            if isinstance(data.get(key), str):
                data[key] = by_code.get(data[key], data[key])
        records.append(
            {
                "type": "observation",
                "id": local[o.id],
                "data": data,
                "citations": cites[(ClaimType.OBSERVATION, o.id)],
                "review_state": _state(graph, "observation", o.id),
            }
        )

    for skew in _rows(
        session, ClockSkew, ClockSkew.incident_id == incident.id, order=ClockSkew.created_at
    ):
        if skew.host_id in local:
            records.append(
                {
                    "type": "clock_skew",
                    "id": f"skew:{local[skew.host_id].removeprefix('obs:')}",
                    "host": local[skew.host_id],
                    "offset_seconds": skew.offset_seconds,
                    "note": skew.note,
                    "citations": cites[(ClaimType.CLOCK_SKEW, skew.id)],
                    "review_state": _state(graph, "clock_skew", skew.id),
                }
            )

    relationships: dict[uuid.UUID, str] = {}
    for r in _rows(session, Relationship, mine, order=Relationship.code):
        if r.source_id in local and r.target_id in local:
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
                    "citations": cites[(ClaimType.RELATIONSHIP, r.id)],
                    "review_state": _state(graph, "relationship", r.id),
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
        for e in _rows(session, Event, Event.incident_id == incident.id, order=Event.code)
        if e.id not in system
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
                "citations": cites[(ClaimType.EVENT, e.id)],
                "review_state": _state(graph, "event", e.id),
            }
        )

    for v in _rows(session, Verdict, Verdict.incident_id == incident.id, order=Verdict.code):
        if v.observation_id in local:
            records.append(
                {
                    "type": "verdict",
                    "id": f"vd:{v.code}",
                    "observation": local[v.observation_id],
                    "verdict": v.verdict.value,
                    "confidence": v.confidence,
                    "citations": cites[(ClaimType.VERDICT, v.id)],
                    "review_state": _state(graph, "verdict", v.id),
                }
            )

    findings = _rows(session, Finding, Finding.incident_id == incident.id, order=Finding.code)
    finding_ids = {f.id: f"fd:{f.code}" for f in findings}
    claim_ids = {**relationships, **event_ids, **finding_ids}

    def finding_cite(link: Link) -> dict[str, Any] | None:
        ref = claim_ids.get(link.target)
        if ref is None:
            return None
        return {
            "target": ref,
            "stance": link.stance.value,
            "locator": link.locator,
            "excerpt": link.excerpt,
        }

    for f in findings:
        by_evidence = [
            {
                "target": c["evidence"],
                "sha256": c["sha256"],
                "stance": c["stance"],
                "locator": c["locator"],
                "excerpt": c["excerpt"],
            }
            for c in cites[(ClaimType.FINDING, f.id)]
        ]
        by_record = [
            c
            for link in graph.links.get(f.id, [])
            if link.kind != "evidence" and (c := finding_cite(link))
        ]
        records.append(
            {
                "type": "finding",
                "id": finding_ids[f.id],
                "statement": f.statement,
                "narrative": f.narrative,
                "confidence": f.confidence,
                "citations": [*by_evidence, *by_record],
                "review_state": _state(graph, "finding", f.id),
            }
        )

    sources = {
        SourceType.OBSERVATION: local,
        SourceType.EVENT: event_ids,
        SourceType.FINDING: finding_ids,
    }
    for link, item in session.execute(
        sa.select(ReferenceLink, ReferenceItem)
        .join(ReferenceItem, ReferenceItem.id == ReferenceLink.reference_id)
        .where(ReferenceLink.incident_id == incident.id, ReferenceLink.deleted_at.is_(None))
        .order_by(ReferenceLink.code)
    ):
        source = sources[link.source_type].get(link.source_id)
        if source is not None:
            records.append(
                {
                    "type": "reference_link",
                    "id": f"link:{link.code}",
                    "link_type": link.type.value,
                    "source": source,
                    "reference": item.external_id or item.code,
                    "confidence": link.confidence,
                    "description": link.description,
                    "citations": cites[(ClaimType.REFERENCE_LINK, link.id)],
                    "review_state": _state(graph, "reference_link", link.id),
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
