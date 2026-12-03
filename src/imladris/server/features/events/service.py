import uuid
from collections import defaultdict
from collections.abc import Collection, Sequence
from datetime import datetime, timedelta

import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.auth import Principal, PrincipalKind, usernames
from imladris.server.codes import next_code
from imladris.server.features.citations.models import Citation, ClaimType
from imladris.server.features.citations.service import add_citation, citations_for
from imladris.server.features.events.models import (
    ClockSkew,
    Event,
    EventLink,
)
from imladris.server.features.events.schemas import (
    COLUMNS,
    ColumnOut,
    EventCitationOut,
    EventIn,
    EventOut,
    ObservationRef,
    SkewIn,
    SkewOut,
    TimelineFilter,
    TimelineOut,
)
from imladris.server.features.evidence.access import hidden_among, restricted_among
from imladris.server.features.evidence.models import Evidence
from imladris.server.features.incident_status.models import IncidentStatusChange
from imladris.server.features.incidents.access import IncidentAccess
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Observation
from imladris.server.features.reference_data.links import add_link, remove_link
from imladris.server.features.reference_data.models import (
    LinkType,
    ReferenceItem,
    ReferenceLink,
    RefKind,
    SourceType,
)
from imladris.server.features.reference_data.service import find_item
from imladris.server.features.reference_data.sources import NAMERS, SOURCES, Source, SourceName
from imladris.server.features.review.models import ClaimReview, ReviewKind, ReviewState
from imladris.server.features.review.states import claim_states


def skew_label(seconds: int) -> str:
    """+3m12s, -1h, +45s."""
    sign = "+" if seconds >= 0 else "-"
    hours, rest = divmod(abs(seconds), 3600)
    minutes, secs = divmod(rest, 60)
    parts = [f"{n}{unit}" for n, unit in ((hours, "h"), (minutes, "m"), (secs, "s")) if n]
    return sign + "".join(parts or ["0s"])


def live_events(incident: Incident) -> list[sa.ColumnElement[bool]]:
    return [Event.incident_id == incident.id, Event.deleted_at.is_(None)]


def find_event(session: Session, incident: Incident, code: str) -> Event:
    event = session.scalar(sa.select(Event).where(*live_events(incident), Event.code == code))
    if event is None:
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Event not found")
    return event


def observation_by_code(session: Session, incident: Incident, code: str) -> Observation:
    found = session.scalar(
        sa.select(Observation).where(
            Observation.incident_id == incident.id,
            Observation.deleted_at.is_(None),
            Observation.code == code,
        )
    )
    if found is None:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, f"{code} is not an Observation in this Incident"
        )
    return found


def _wanted_observations(
    session: Session,
    incident: Incident,
    observations: Sequence[str] | None,
    threat_actors: Sequence[str] | None,
    current: dict[uuid.UUID, Observation],
) -> set[uuid.UUID]:
    """Observation ids the Event should link to; a list left as None keeps its current links."""
    keep_plain = {i for i, o in current.items() if o.kind != "threat_actor"}
    keep_actors = {i for i, o in current.items() if o.kind == "threat_actor"}
    plain = (
        {observation_by_code(session, incident, c).id for c in dict.fromkeys(observations)}
        if observations is not None
        else keep_plain
    )
    actors: set[uuid.UUID] = set()
    if threat_actors is not None:
        for code in dict.fromkeys(threat_actors):
            found = observation_by_code(session, incident, code)
            if found.kind != "threat_actor":
                raise HTTPException(
                    status.HTTP_422_UNPROCESSABLE_CONTENT, f"{code} is not a Threat Actor"
                )
            actors.add(found.id)
    else:
        actors = keep_actors
    if observations is not None and threat_actors is None:
        actors |= {i for i in plain if i in keep_actors}
    return plain | actors


def sync_links(
    session: Session,
    incident: Incident,
    event: Event,
    *,
    observations: Sequence[str] | None,
    threat_actors: Sequence[str] | None,
    attack_patterns: Sequence[str] | None,
) -> None:
    """Make the Event's live links equal the given lists (None leaves that list alone)."""
    live = session.scalars(
        sa.select(EventLink).where(EventLink.event_id == event.id, EventLink.deleted_at.is_(None))
    ).all()
    have = {link.observation_id: link for link in live}
    current = {
        o.id: o for o in session.scalars(sa.select(Observation).where(Observation.id.in_(have)))
    }
    if observations is not None or threat_actors is not None:
        wanted = _wanted_observations(session, incident, observations, threat_actors, current)
        for oid, link in have.items():
            if oid not in wanted:
                link.soft_delete()
        for oid in wanted - have.keys():
            session.add(EventLink(incident_id=incident.id, event_id=event.id, observation_id=oid))
    if attack_patterns is not None:
        _sync_attack_patterns(session, incident, event, attack_patterns)
    session.flush()


def _event_links(session: Session, event: Event) -> list[tuple[ReferenceLink, str]]:
    return [
        (link, ext or "")
        for link, ext in session.execute(
            sa.select(ReferenceLink, ReferenceItem.external_id)
            .join(ReferenceItem, ReferenceItem.id == ReferenceLink.reference_id)
            .where(
                ReferenceLink.source_type == SourceType.EVENT,
                ReferenceLink.source_id == event.id,
                ReferenceLink.type == LinkType.USES,
                ReferenceLink.deleted_at.is_(None),
            )
            .order_by(ReferenceLink.code)
        )
    ]


def _sync_attack_patterns(
    session: Session, incident: Incident, event: Event, patterns: Sequence[str]
) -> None:
    items: dict[str, ReferenceItem] = {}
    for ref in dict.fromkeys(patterns):
        try:
            item = find_item(session, ref, kind=RefKind.ATTACK_PATTERN)
        except HTTPException:
            raise HTTPException(
                status.HTTP_422_UNPROCESSABLE_CONTENT,
                f"{ref} is not an Attack Pattern in Reference Data",
            ) from None
        items[item.external_id or item.code] = item
    have = {ext: link for link, ext in _event_links(session, event)}
    for ext, link in have.items():
        if ext not in items:
            remove_link(session, link)
    source = Source(SourceType.EVENT, event.id, event.code, event.description)
    for ext, item in items.items():
        if ext not in have:
            add_link(session, incident, source, LinkType.USES, item)


def skews(
    session: Session, incident: Incident, *, accepted_only: bool = False
) -> dict[uuid.UUID, SkewOut]:
    """Live Clock Skew per Host id, with the Evidence that backs it.

    `accepted_only` leaves out proposed and rejected skews: only an accepted one shifts times."""
    rows = session.execute(
        sa.select(ClockSkew, Observation, Principal.username)
        .join(Observation, Observation.id == ClockSkew.host_id)
        .join(Principal, Principal.id == ClockSkew.created_by)
        .where(ClockSkew.incident_id == incident.id, ClockSkew.deleted_at.is_(None))
    ).all()
    states = claim_states(session, ReviewKind.CLOCK_SKEW, [s.id for s, _, _ in rows])
    rows = [r for r in rows if not accepted_only or states[r[0].id] is ReviewState.ACCEPTED]
    cited = citations_for(session, ClaimType.CLOCK_SKEW, [s.id for s, _, _ in rows])
    return {
        s.host_id: SkewOut(
            code=s.code,
            review_state=states[s.id],
            host=ObservationRef(code=host.code, kind=host.kind, name=host.name),
            offset_seconds=s.offset_seconds,
            label=skew_label(s.offset_seconds),
            note=s.note,
            evidence=[c.evidence for c in cited[s.id]],
            recorded_by=username,
            recorded_at=s.created_at,
        )
        for s, host, username in rows
    }


def _event_resolver(session: Session, incident: Incident, code: str) -> Source | None:
    found = session.scalar(
        sa.select(Event).where(
            Event.incident_id == incident.id, Event.code == code, Event.deleted_at.is_(None)
        )
    )
    return (
        None if found is None else Source(SourceType.EVENT, found.id, found.code, found.description)
    )


def _event_names(session: Session, ids: list[uuid.UUID]) -> dict[uuid.UUID, SourceName]:
    rows = session.execute(
        sa.select(Event.id, Event.code, Event.description).where(Event.id.in_(ids))
    )
    return {i: SourceName(code, text) for i, code, text in rows}


SOURCES[SourceType.EVENT] = _event_resolver
NAMERS[SourceType.EVENT] = _event_names


def event_views(session: Session, incident: Incident, events: Sequence[Event]) -> list[EventOut]:
    """Events with Clock Skew applied, from the first linked Host that has one."""
    ids = [e.id for e in events]
    links: dict[uuid.UUID, list[tuple[EventLink, Observation | None]]] = defaultdict(list)
    for link, obs in session.execute(
        sa.select(EventLink, Observation)
        .outerjoin(Observation, Observation.id == EventLink.observation_id)
        .where(EventLink.event_id.in_(ids), EventLink.deleted_at.is_(None))
        .order_by(EventLink.created_at, EventLink.id)
    ):
        links[link.event_id].append((link, obs))
    counts = {
        cid: n
        for cid, n in session.execute(
            sa.select(Citation.claim_id, sa.func.count())
            .where(
                Citation.claim_type == ClaimType.EVENT,
                Citation.claim_id.in_(ids),
                Citation.deleted_at.is_(None),
            )
            .group_by(Citation.claim_id)
        )
    }
    authors = usernames(session, {e.created_by for e in events})
    states = dict(
        session.execute(
            sa.select(ClaimReview.claim_id, ClaimReview.state).where(
                ClaimReview.claim_kind == ReviewKind.EVENT,
                ClaimReview.claim_id.in_(ids),
                ClaimReview.deleted_at.is_(None),
            )
        ).all()
    )
    system = set(
        session.scalars(
            sa.select(IncidentStatusChange.event_id).where(
                IncidentStatusChange.event_id.in_(ids), IncidentStatusChange.deleted_at.is_(None)
            )
        )
    )
    skew_by_host = skews(session, incident, accepted_only=True)
    patterns: dict[uuid.UUID, list[tuple[ReferenceLink, str]]] = defaultdict(list)
    for ref_link, ext in session.execute(
        sa.select(ReferenceLink, ReferenceItem.external_id)
        .join(ReferenceItem, ReferenceItem.id == ReferenceLink.reference_id)
        .where(
            ReferenceLink.source_type == SourceType.EVENT,
            ReferenceLink.source_id.in_(ids),
            ReferenceLink.type == LinkType.USES,
            ReferenceLink.deleted_at.is_(None),
        )
        .order_by(ReferenceLink.code)
    ):
        patterns[ref_link.source_id].append((ref_link, ext or ""))
    out: list[EventOut] = []
    for e in events:
        pairs = links[e.id]
        linked = [o for _, o in pairs if o is not None]
        refs = [ObservationRef(code=o.code, kind=o.kind, name=o.name) for o in linked]
        hosts = [r for r in refs if r.kind == "host"]
        skewed = sorted((o for o in linked if o.id in skew_by_host), key=lambda o: o.code)
        skew = skew_by_host[skewed[0].id] if skewed else None
        shift = timedelta(seconds=skew.offset_seconds if skew else 0)
        n = counts.get(e.id, 0)
        out.append(
            EventOut(
                code=e.code,
                kind=e.kind,
                description=e.description,
                time=e.starts_at + shift,
                end_time=e.ends_at + shift if e.ends_at else None,
                recorded_time=e.starts_at,
                precision=e.precision,
                original_timestamp=e.original_timestamp,
                source_zone=e.source_zone,
                skew=skew,
                other_skew_hosts=[o.code for o in skewed[1:]],
                hosts=hosts,
                user_accounts=[r for r in refs if r.kind == "user_account"],
                observations=refs,
                threat_actors=[o.code for o in linked if o.kind == "threat_actor"],
                attack_patterns=[ext for _, ext in patterns.get(e.id, [])],
                author=authors[e.created_by],
                recorded_at=e.recorded_at,
                citation_count=n,
                uncited=n == 0 and e.id not in system,
                system=e.id in system,
                review_state=states.get(e.id, ReviewState.ACCEPTED),
                import_code=e.import_code,
            )
        )
    return out


def _matches(e: EventOut, f: TimelineFilter, start: datetime | None, end: datetime | None) -> bool:
    if f.review_state and e.review_state not in f.review_state:
        return False
    if f.host and not {h.code for h in e.hosts} & set(f.host):
        return False
    if f.user_account and not {a.code for a in e.user_accounts} & set(f.user_account):
        return False
    if f.observation and not {o.code for o in e.observations} & set(f.observation):
        return False
    if start and (e.end_time or e.time) < start:
        return False
    if end and e.time > end:
        return False
    if f.kind and e.kind != f.kind:
        return False
    if f.text and f.text.lower() not in f"{e.code} {e.description}".lower():
        return False
    if f.threat_actor and not any(f.threat_actor.lower() in t.lower() for t in e.threat_actors):
        return False
    if f.attack_pattern and not any(
        f.attack_pattern.lower() in t.lower() for t in e.attack_patterns
    ):
        return False
    if f.author and e.author != f.author:
        return False
    return not (
        (f.citations == "cites" and e.citation_count == 0)
        or (f.citations == "without" and not e.uncited)
    )


def build_timeline(
    session: Session,
    incident: Incident,
    f: TimelineFilter,
    columns: Sequence[str],
    *,
    drop_proposed: bool = False,
) -> TimelineOut:
    """Events ordered by skew-applied time and filtered; the Timeline is never stored or edited."""
    events = session.scalars(sa.select(Event).where(*live_events(incident))).all()
    views = event_views(session, incident, events) if events else []
    matched = [
        v
        for v in views
        if _matches(v, f, f.time_from, f.time_to)
        and not (drop_proposed and v.review_state == "proposed")
    ]
    matched.sort(key=lambda v: (v.time, v.code))
    return TimelineOut(
        total=len(views),
        matched=len(matched),
        uncited=sum(v.uncited for v in matched),
        columns=[ColumnOut(key=c, label=COLUMNS[c]) for c in columns],
        available_columns=[ColumnOut(key=k, label=v) for k, v in COLUMNS.items()],
        events=matched,
    )


def citation_views(
    session: Session,
    access: IncidentAccess,
    claim_type: ClaimType,
    claim_ids: Collection[uuid.UUID],
) -> dict[uuid.UUID, list[EventCitationOut]]:
    """Citations with Restricted Evidence cut down to code and hash unless the reader is named."""
    cited = citations_for(session, claim_type, claim_ids)
    codes = {c.evidence for items in cited.values() for c in items}
    evidence = {
        e.code: e
        for e in session.scalars(
            sa.select(Evidence).where(
                Evidence.incident_id == access.incident.id, Evidence.code.in_(codes)
            )
        )
    }
    hidden_ids = hidden_among(session, access.principal, [e.id for e in evidence.values()])
    out: dict[uuid.UUID, list[EventCitationOut]] = {}
    for claim_id, items in cited.items():
        out[claim_id] = []
        for c in items:
            ev = evidence[c.evidence]
            hidden = ev.id in hidden_ids
            out[claim_id].append(
                EventCitationOut(
                    id=c.id,
                    evidence=c.evidence,
                    sha256=ev.sha256,
                    restricted=hidden,
                    evidence_title="" if hidden else c.evidence_title,
                    stance=c.stance.value,
                    locator="" if hidden else c.locator,
                    excerpt="" if hidden else c.excerpt,
                    cited_by=c.cited_by,
                    cited_at=c.cited_at,
                )
            )
    return out


def exportable_citations(
    session: Session, incident: Incident, event_ids: Collection[uuid.UUID]
) -> dict[uuid.UUID, list[dict[str, str]]]:
    """Per Event: Evidence code, hash, locator, excerpt. No excerpts of Restricted Evidence."""
    rows = session.execute(
        sa.select(Citation, Evidence)
        .join(Evidence, Evidence.id == Citation.evidence_id)
        .where(
            Citation.incident_id == incident.id,
            Citation.claim_type == ClaimType.EVENT,
            Citation.claim_id.in_(event_ids),
            Citation.deleted_at.is_(None),
        )
        .order_by(Citation.created_at, Citation.id)
    ).all()
    restricted = restricted_among(session, [ev.id for _, ev in rows])
    out: dict[uuid.UUID, list[dict[str, str]]] = defaultdict(list)
    for c, ev in rows:
        hidden = ev.id in restricted
        out[c.claim_id].append(
            {
                "evidence": ev.code,
                "sha256": ev.sha256,
                "stance": c.stance.value,
                "locator": "" if hidden else c.locator,
                "excerpt": "" if hidden else c.excerpt,
            }
        )
    return out


def record_event(session: Session, incident: Incident, body: EventIn) -> Event:
    check_range(body.time, body.end_time)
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


def check_range(start: datetime, end: datetime | None) -> None:
    if end is not None and end < start:
        raise HTTPException(
            status.HTTP_422_UNPROCESSABLE_CONTENT, "end_time must not be before time"
        )


def replace_clock_skew(
    session: Session, incident: Incident, principal: Principal, host_id: uuid.UUID, body: SkewIn
) -> ClockSkew:
    live = list(
        session.scalars(
            sa.select(ClockSkew).where(ClockSkew.host_id == host_id, ClockSkew.deleted_at.is_(None))
        )
    )
    if principal.kind is PrincipalKind.AGENT and any(
        s == ReviewState.ACCEPTED
        for s in claim_states(session, ReviewKind.CLOCK_SKEW, [o.id for o in live]).values()
    ):
        raise HTTPException(
            status.HTTP_409_CONFLICT,
            "The Host has an accepted Clock Skew; a person has to replace it",
        )
    for old in live:
        old.soft_delete()
    session.flush()
    skew = ClockSkew(
        incident_id=incident.id,
        host_id=host_id,
        code=next_code(session, "CS", incident_id=incident.id),
        offset_seconds=body.offset_seconds,
        note=body.note,
    )
    session.add(skew)
    session.flush()
    for citation in body.citations:
        add_citation(session, incident, ClaimType.CLOCK_SKEW, skew.id, citation)
    return skew
