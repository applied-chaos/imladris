import hashlib
import uuid
from datetime import datetime
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, Depends, HTTPException, Path, Query, Response
from pydantic import AwareDatetime
from sqlalchemy.orm import Session

from imladris.server.audit import AuditEntry, utcnow
from imladris.server.auth import DbSession, Principal
from imladris.server.codes import next_code
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.citations.schemas import CitationIn
from imladris.server.features.citations.service import add_citation, remove_citation
from imladris.server.features.events import merge as _merge  # noqa: F401  registers Events with Merge
from imladris.server.features.events.exports import RENDERERS, ExportContext
from imladris.server.features.events.models import (
    ClockSkew,
    Event,
    EventKind,
    SavedFilter,
    TimelineExport,
)
from imladris.server.features.events.schemas import (
    DEFAULT_COLUMNS,
    EventCitationOut,
    EventDetail,
    EventIn,
    EventPatch,
    ExportIn,
    ExportOut,
    SavedFilterIn,
    SavedFilterOut,
    SkewIn,
    SkewOut,
    TimelineFilter,
    TimelineOut,
    normalise_columns,
)
from imladris.server.features.events.service import (
    _event_links,
    build_timeline,
    citation_views,
    event_views,
    exportable_citations,
    find_event,
    observation_by_code,
    skews,
    sync_links,
)
from imladris.server.features.evidence.api import _named
from imladris.server.features.findings.models import Finding, FindingLink, LinkTarget
from imladris.server.features.incident_status.models import IncidentStatusChange
from imladris.server.features.incidents.access import AsAnalyst, AsViewer, IncidentAccess
from imladris.server.features.incidents.audit_masks import audit_mask
from imladris.server.features.incidents.models import Incident
from imladris.server.features.reference_data.links import remove_link
from imladris.server.features.review.models import ReviewState

router = APIRouter(prefix="/incidents/{incident_code}", tags=["events"])


def _hidden_citation_audit(
    session: DbSession, access: IncidentAccess, entries: list[AuditEntry]
) -> set[int]:
    """Citations that quote Restricted Evidence the caller may not read."""
    ids = [uuid.UUID(str((e.after or e.before or {})["evidence_id"])) for e in entries]
    named = _named(session, ids)
    return {
        e.id
        for e, evidence_id in zip(entries, ids, strict=True)
        if evidence_id in named and access.principal.id not in named[evidence_id]
    }


audit_mask(
    "citation",
    _hidden_citation_audit,
    (
        "id",
        "incident_id",
        "claim_type",
        "claim_id",
        "evidence_id",
        "stance",
        "created_at",
        "created_by",
        "deleted_at",
        "deleted_by",
    ),
)

EventPath = Annotated[str, Path(pattern=r"^EVT-\d+$")]
HostPath = Annotated[str, Path(pattern=r"^[A-Z]{2}-\d+$")]


def _detail(session: DbSession, access: IncidentAccess, event: Event) -> EventDetail:
    [view] = event_views(session, access.incident, [event])
    cites = citation_views(session, access, ClaimType.EVENT, [event.id])[event.id]
    return EventDetail(**view.model_dump(), citations=cites)


def _check_range(start: datetime, end: datetime | None) -> None:
    if end is not None and end < start:
        raise HTTPException(422, "end_time must not be before time")


def _citing_findings(session: DbSession, event: Event) -> list[str]:
    return list(
        session.scalars(
            sa.select(Finding.code)
            .join(FindingLink, FindingLink.finding_id == Finding.id)
            .where(
                FindingLink.target_type == LinkTarget.EVENT,
                FindingLink.target_id == event.id,
                FindingLink.deleted_at.is_(None),
                Finding.deleted_at.is_(None),
            )
            .order_by(Finding.code)
        )
    )


def _ensure_changeable(session: DbSession, event: Event) -> None:
    """An Incident Status Event is the record of that change, so it stays as written."""
    if session.scalar(
        sa.select(IncidentStatusChange.id).where(
            IncidentStatusChange.event_id == event.id, IncidentStatusChange.deleted_at.is_(None)
        )
    ):
        raise HTTPException(409, f"{event.code} records an Incident Status change and is fixed")


def record_event(session: Session, incident: Incident, body: EventIn) -> Event:
    _check_range(body.time, body.end_time)
    event = Event(
        incident_id=incident.id,
        code=next_code(session, "EVT", incident_id=incident.id),
        kind=body.kind,
        description=body.description,
        starts_at=body.time,
        ends_at=body.end_time,
        precision=body.precision,
        original_timestamp=body.original_timestamp,
        source_zone=body.source_zone,
    )
    session.add(event)
    session.flush()
    sync_links(
        session,
        incident,
        event,
        observations=body.observations,
        threat_actors=body.threat_actors,
        attack_patterns=body.attack_patterns,
    )
    for citation in body.citations:
        add_citation(session, incident, ClaimType.EVENT, event.id, citation)
    session.flush()
    return event


@router.post("/events", status_code=201)
def create_event(body: EventIn, access: AsAnalyst, session: DbSession) -> EventDetail:
    """Record an Event. An Agent's Events start `proposed`; a human's start `accepted`."""
    event = record_event(session, access.incident, body)
    session.commit()
    return _detail(session, access, event)


@router.get("/events/{event_code}")
def get_event(event_code: EventPath, access: AsViewer, session: DbSession) -> EventDetail:
    return _detail(session, access, find_event(session, access.incident, event_code))


@router.patch("/events/{event_code}")
def edit_event(
    event_code: EventPath, body: EventPatch, access: AsAnalyst, session: DbSession
) -> EventDetail:
    """Change an Event. Accept or reject it through the review queue."""
    event = find_event(session, access.incident, event_code)
    _ensure_changeable(session, event)
    changes = body.model_dump(
        exclude_unset=True, exclude={"observations", "threat_actors", "attack_patterns", "time"}
    )
    for field, value in changes.items():
        if value is None and field in {"kind", "description", "precision", "source_zone"}:
            raise HTTPException(422, f"{field} cannot be empty")
        setattr(event, {"end_time": "ends_at"}.get(field, field), value)
    if body.time is not None:
        event.starts_at = body.time
    _check_range(event.starts_at, event.ends_at)
    sync_links(
        session,
        access.incident,
        event,
        observations=body.observations,
        threat_actors=body.threat_actors,
        attack_patterns=body.attack_patterns,
    )
    session.commit()
    return _detail(session, access, event)


@router.delete("/events/{event_code}", status_code=204)
def delete_event(event_code: EventPath, access: AsAnalyst, session: DbSession) -> None:
    """Remove an Event recorded in error; refused while a Finding cites it."""
    event = find_event(session, access.incident, event_code)
    _ensure_changeable(session, event)
    citing = _citing_findings(session, event)
    if citing:
        raise HTTPException(409, f"Cited by {', '.join(citing)}; remove those Citations first")
    for link, _ in _event_links(session, event):
        remove_link(session, link)
    event.soft_delete()
    session.commit()


def _own_citation(session: DbSession, event: Event, citation_id: uuid.UUID) -> None:
    owned = session.scalar(
        sa.select(Citation.id).where(
            Citation.id == citation_id,
            Citation.claim_type == ClaimType.EVENT,
            Citation.claim_id == event.id,
            Citation.deleted_at.is_(None),
        )
    )
    if owned is None:
        raise HTTPException(404, "Citation not found")


@router.post("/events/{event_code}/citations", status_code=201)
def cite_event(
    event_code: EventPath, body: CitationIn, access: AsAnalyst, session: DbSession
) -> EventCitationOut:
    event = find_event(session, access.incident, event_code)
    citation = add_citation(session, access.incident, ClaimType.EVENT, event.id, body)
    session.commit()
    return next(c for c in _detail(session, access, event).citations if c.id == citation.id)


@router.delete("/events/{event_code}/citations/{citation_id}", status_code=204)
def uncite_event(
    event_code: EventPath, citation_id: uuid.UUID, access: AsAnalyst, session: DbSession
) -> None:
    _own_citation(session, find_event(session, access.incident, event_code), citation_id)
    remove_citation(session, access.incident, citation_id)
    session.commit()


def _host(session: DbSession, access: IncidentAccess, code: str) -> uuid.UUID:
    host = observation_by_code(session, access.incident, code)
    if host.kind != "host":
        raise HTTPException(422, f"{code} is not a Host in this Incident")
    return host.id


@router.put("/hosts/{host_code}/clock-skew")
def set_clock_skew(
    host_code: HostPath, body: SkewIn, access: AsAnalyst, session: DbSession
) -> SkewOut:
    """Record the Clock Skew of a Host, backed by Evidence. It replaces the Host's earlier skew."""
    host_id = _host(session, access, host_code)
    for old in session.scalars(
        sa.select(ClockSkew).where(ClockSkew.host_id == host_id, ClockSkew.deleted_at.is_(None))
    ):
        old.soft_delete()
    session.flush()
    skew = ClockSkew(
        incident_id=access.incident.id,
        host_id=host_id,
        offset_seconds=body.offset_seconds,
        note=body.note,
    )
    session.add(skew)
    session.flush()
    for citation in body.citations:
        add_citation(session, access.incident, ClaimType.CLOCK_SKEW, skew.id, citation)
    session.commit()
    return skews(session, access.incident)[host_id]


@router.get("/hosts/{host_code}/clock-skew")
def get_clock_skew(host_code: HostPath, access: AsViewer, session: DbSession) -> SkewOut:
    found = skews(session, access.incident).get(_host(session, access, host_code))
    if found is None:
        raise HTTPException(404, "No Clock Skew recorded for this Host")
    return found


@router.delete("/hosts/{host_code}/clock-skew", status_code=204)
def clear_clock_skew(host_code: HostPath, access: AsAnalyst, session: DbSession) -> None:
    host_id = _host(session, access, host_code)
    live = session.scalars(
        sa.select(ClockSkew).where(ClockSkew.host_id == host_id, ClockSkew.deleted_at.is_(None))
    ).all()
    if not live:
        raise HTTPException(404, "No Clock Skew recorded for this Host")
    for skew in live:
        skew.soft_delete()
    session.commit()


@router.get("/clock-skews")
def list_clock_skews(access: AsViewer, session: DbSession) -> list[SkewOut]:
    return sorted(skews(session, access.incident).values(), key=lambda s: s.host.code)


def _query_filter(
    review_state: Annotated[list[ReviewState] | None, Query()] = None,
    host: Annotated[list[str] | None, Query()] = None,
    user_account: Annotated[list[str] | None, Query()] = None,
    time_from: Annotated[AwareDatetime | None, Query(alias="from")] = None,
    time_to: Annotated[AwareDatetime | None, Query(alias="to")] = None,
    kind: EventKind | None = None,
    text: str = "",
    threat_actor: str = "",
    attack_pattern: str = "",
    author: str = "",
    citations: str = "all",
    observation: Annotated[list[str] | None, Query()] = None,
) -> TimelineFilter:
    return TimelineFilter.model_validate(
        {
            "review_state": review_state or [],
            "host": host or [],
            "user_account": user_account or [],
            "time_from": time_from,
            "time_to": time_to,
            "kind": kind,
            "text": text,
            "threat_actor": threat_actor,
            "attack_pattern": attack_pattern,
            "author": author,
            "citations": citations,
            "observation": observation or [],
        }
    )


def _columns(columns: list[str] | None) -> list[str]:
    try:
        return normalise_columns(columns or DEFAULT_COLUMNS)
    except ValueError as err:
        raise HTTPException(422, str(err)) from None


@router.get("/timeline")
def get_timeline(
    access: AsViewer,
    session: DbSession,
    filters: Annotated[TimelineFilter, Depends(_query_filter)],
    columns: Annotated[list[str] | None, Query()] = None,
) -> TimelineOut:
    """Events in skew-applied time order, filtered. Read-only: the Timeline has no write routes."""
    return build_timeline(session, access.incident, filters, _columns(columns))


def _saved_out(session: DbSession, row: SavedFilter) -> SavedFilterOut:
    username = session.scalar(sa.select(Principal.username).where(Principal.id == row.created_by))
    return SavedFilterOut(
        id=row.id,
        name=row.name,
        filters=TimelineFilter.model_validate(row.filters),
        columns=row.columns,
        saved_by=username or "",
        saved_at=row.created_at,
    )


def _saved(session: DbSession, access: IncidentAccess, filter_id: uuid.UUID) -> SavedFilter:
    row = session.scalar(
        sa.select(SavedFilter).where(
            SavedFilter.id == filter_id,
            SavedFilter.incident_id == access.incident.id,
            SavedFilter.deleted_at.is_(None),
        )
    )
    if row is None:
        raise HTTPException(404, "Saved filter not found")
    return row


def _name_free(
    session: DbSession, access: IncidentAccess, name: str, own: uuid.UUID | None
) -> None:
    clash = session.scalar(
        sa.select(SavedFilter.id).where(
            SavedFilter.incident_id == access.incident.id,
            sa.func.lower(SavedFilter.name) == name.lower(),
            SavedFilter.deleted_at.is_(None),
            SavedFilter.id != own if own else sa.true(),
        )
    )
    if clash is not None:
        raise HTTPException(409, f"A saved filter named {name!r} already exists")


@router.get("/timeline/filters")
def list_saved_filters(access: AsViewer, session: DbSession) -> list[SavedFilterOut]:
    rows = session.scalars(
        sa.select(SavedFilter)
        .where(SavedFilter.incident_id == access.incident.id, SavedFilter.deleted_at.is_(None))
        .order_by(SavedFilter.created_at, SavedFilter.id)
    )
    return [_saved_out(session, r) for r in rows]


@router.post("/timeline/filters", status_code=201)
def save_filter(body: SavedFilterIn, access: AsAnalyst, session: DbSession) -> SavedFilterOut:
    """Save the filters and the column set under a name."""
    _name_free(session, access, body.name, None)
    row = SavedFilter(
        incident_id=access.incident.id,
        name=body.name,
        filters=body.filters.model_dump(mode="json"),
        columns=body.columns,
    )
    session.add(row)
    session.commit()
    return _saved_out(session, row)


@router.put("/timeline/filters/{filter_id}")
def replace_filter(
    filter_id: uuid.UUID, body: SavedFilterIn, access: AsAnalyst, session: DbSession
) -> SavedFilterOut:
    row = _saved(session, access, filter_id)
    _name_free(session, access, body.name, row.id)
    row.name = body.name
    row.filters = body.filters.model_dump(mode="json")
    row.columns = body.columns
    session.commit()
    return _saved_out(session, row)


@router.delete("/timeline/filters/{filter_id}", status_code=204)
def delete_filter(filter_id: uuid.UUID, access: AsAnalyst, session: DbSession) -> None:
    _saved(session, access, filter_id).soft_delete()
    session.commit()


def _describe(f: TimelineFilter) -> str:
    parts = [
        f"{label} {value}"
        for label, value in (
            ("Review State", ", ".join(s.value for s in f.review_state)),
            ("Host", ", ".join(f.host)),
            ("User Account", ", ".join(f.user_account)),
            ("from", f.time_from.strftime("%Y-%m-%d %H:%M") if f.time_from else ""),
            ("to", f.time_to.strftime("%Y-%m-%d %H:%M") if f.time_to else ""),
            ("kind", f.kind.value if f.kind else ""),
            ("text", f.text),
            ("Threat Actor", f.threat_actor),
            ("Attack Pattern", f.attack_pattern),
            ("Author", f.author),
            ("Citations", "" if f.citations == "all" else f.citations),
        )
        if value
    ]
    return ", ".join(parts) or "none"


@router.post("/timeline/export")
def export_timeline(body: ExportIn, access: AsViewer, session: DbSession) -> Response:
    """Export the Timeline with the given filter and columns.

    Excerpts of Restricted Evidence are never included. The export is recorded in the
    audit history with the SHA-256 of the file, also sent as `X-Export-SHA256`.
    """
    incident = access.incident
    tl = build_timeline(
        session, incident, body.filters, body.columns, drop_proposed=not body.include_proposed
    )
    ids = {
        code: eid
        for code, eid in session.execute(
            sa.select(Event.code, Event.id).where(
                Event.incident_id == incident.id, Event.deleted_at.is_(None)
            )
        )
    }
    by_id = exportable_citations(session, incident, [ids[e.code] for e in tl.events])
    ctx = ExportContext(
        incident_code=incident.code,
        incident_title=incident.title,
        generated_at=utcnow(),
        generated_by=access.principal.username,
        filter_text=_describe(body.filters),
        options=body,
        citations={code: by_id.get(ids[code], []) for code in (e.code for e in tl.events)},
    )
    rendered = RENDERERS[body.format](ctx, tl)
    digest = hashlib.sha256(rendered.content).hexdigest()
    session.add(
        TimelineExport(
            incident_id=incident.id,
            format=body.format,
            sha256=digest,
            size_bytes=len(rendered.content),
            event_count=tl.matched,
            filters=body.filters.model_dump(mode="json"),
            columns=[c.key for c in tl.columns],
            options=body.model_dump(
                mode="json", include={"include_original", "include_citations", "include_proposed"}
            ),
        )
    )
    session.commit()
    return Response(
        rendered.content,
        media_type=rendered.media_type,
        headers={
            "Content-Disposition": (
                f'attachment; filename="{incident.code}-timeline.{rendered.extension}"'
            ),
            "X-Export-SHA256": digest,
            "X-Content-Type-Options": "nosniff",
        },
    )


@router.get("/timeline/exports")
def list_exports(access: AsViewer, session: DbSession, limit: int = 20) -> list[ExportOut]:
    """Past exports, newest first."""
    rows = session.execute(
        sa.select(TimelineExport, Principal.username)
        .join(Principal, Principal.id == TimelineExport.created_by)
        .where(TimelineExport.incident_id == access.incident.id)
        .order_by(TimelineExport.created_at.desc())
        .limit(min(limit, 100))
    )
    return [
        ExportOut(
            id=x.id,
            format=x.format,
            sha256=x.sha256,
            size_bytes=x.size_bytes,
            event_count=x.event_count,
            exported_by=name,
            exported_at=x.created_at,
        )
        for x, name in rows
    ]
