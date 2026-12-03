import json
from typing import Annotated, Any

import sqlalchemy as sa
from fastapi import APIRouter, File, HTTPException, Path, Query, UploadFile
from sqlalchemy.orm import Session

from imladris.server.auth import CurrentPrincipal, DbSession, Principal
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Observation
from imladris.server.features.observations.schemas import confidence_label
from imladris.server.features.reference_data import links, proposals
from imladris.server.features.reference_data.importer import BundleError, load_bundle
from imladris.server.features.reference_data.models import (
    LinkType,
    ReferenceItem,
    ReferenceLink,
    ReferenceRelation,
    ReferenceSync,
    RefKind,
)
from imladris.server.features.reference_data.schemas import (
    ImportOut,
    IncidentLinkOut,
    ReferenceDetail,
    ReferenceIn,
    ReferenceList,
    ReferenceOut,
    ReferencePatch,
    ReferenceRelated,
    RelatedIn,
    SyncOut,
)
from imladris.server.features.reference_data.service import (
    apply_create,
    apply_patch,
    can_edit,
    can_propose,
    find_item,
    history,
    related,
    require_editor,
    to_out,
    visible_incidents,
)
from imladris.server.features.reference_data.sources import SourceName
from imladris.server.features.review.models import ReviewKind
from imladris.server.features.review.states import claim_states

router = APIRouter(tags=["reference-data"])
router.include_router(links.router)
router.include_router(proposals.router)
RefPath = Annotated[
    str, Path(pattern=r"^(REF-(TA|IS|AP|VU)-\d+|T\d{4}(\.\d{3})?|CVE-\d{4}-\d{4,})$")
]
MAX_BUNDLE = 200 * 1024 * 1024


@router.get("/reference-data")
def list_reference_data(
    principal: CurrentPrincipal,
    session: DbSession,
    kind: Annotated[RefKind, Query()] = RefKind.INTRUSION_SET,
    q: Annotated[str | None, Query(description="Matches code, name, id or alias")] = None,
    limit: Annotated[int, Query(ge=1, le=500)] = 100,
    offset: Annotated[int, Query(ge=0)] = 0,
) -> ReferenceList:
    """Shared Reference Data of one kind, with the size of every kind for the tabs."""
    query = sa.select(ReferenceItem).where(
        ReferenceItem.kind == kind, ReferenceItem.deleted_at.is_(None)
    )
    if q:
        like = f"%{q.lower()}%"
        query = query.where(
            sa.or_(
                sa.func.lower(ReferenceItem.code).like(like),
                sa.func.lower(ReferenceItem.name).like(like),
                sa.func.lower(sa.func.coalesce(ReferenceItem.external_id, "")).like(like),
                sa.func.lower(ReferenceItem.attributes["aliases"].as_string()).like(like),
            )
        )
    total = session.scalar(sa.select(sa.func.count()).select_from(query.subquery())) or 0
    page = session.scalars(
        query.order_by(ReferenceItem.natural_key, ReferenceItem.code).limit(limit).offset(offset)
    ).all()
    counts = {k: 0 for k in RefKind} | dict(
        session.execute(
            sa.select(ReferenceItem.kind, sa.func.count())
            .where(ReferenceItem.deleted_at.is_(None))
            .group_by(ReferenceItem.kind)
        ).all()
    )
    sync = session.scalar(sa.select(ReferenceSync).order_by(ReferenceSync.created_at.desc()))
    return ReferenceList(
        can_edit=can_edit(session, principal),
        can_propose=can_propose(session, principal),
        items=to_out(session, principal, list(page)),
        total=total,
        counts=counts,
        last_sync=None
        if sync is None
        else SyncOut(source=sync.source, at=sync.created_at, counts=sync.counts),
    )


@router.post("/reference-data", status_code=201)
def create_reference_item(
    body: ReferenceIn, principal: CurrentPrincipal, session: DbSession
) -> ReferenceOut:
    """Add an item; Leads and Admins only."""
    require_editor(session, principal)
    item = apply_create(session, body)
    session.commit()
    return to_out(session, principal, [item])[0]


@router.patch("/reference-data/{ref}")
def edit_reference_item(
    ref: RefPath, body: ReferencePatch, principal: CurrentPrincipal, session: DbSession
) -> ReferenceOut:
    """Change a name, description or attributes; the old values stay in the history."""
    require_editor(session, principal)
    item = find_item(session, ref)
    apply_patch(session, item, body)
    session.commit()
    return to_out(session, principal, [item])[0]


@router.post("/reference-data/{ref}/relations", status_code=201)
def add_relation(
    ref: RefPath, body: RelatedIn, principal: CurrentPrincipal, session: DbSession
) -> ReferenceDetail:
    """State that an Intrusion Set or Threat Actor `uses` an Attack Pattern, or that a Threat
    Actor is `attributed-to` an Intrusion Set."""
    require_editor(session, principal)
    source = find_item(session, ref)
    target = find_item(session, body.target)
    allowed = {
        LinkType.USES: {RefKind.INTRUSION_SET, RefKind.THREAT_ACTOR},
        LinkType.ATTRIBUTED_TO: {RefKind.THREAT_ACTOR},
    }[body.type]
    target_kind = RefKind.ATTACK_PATTERN if body.type == LinkType.USES else RefKind.INTRUSION_SET
    if source.kind not in allowed or target.kind != target_kind:
        raise HTTPException(
            422, f"A {source.kind.value} cannot {body.type.value} a {target.kind.value}"
        )
    exists = session.scalar(
        sa.select(ReferenceRelation.id).where(
            ReferenceRelation.type == body.type,
            ReferenceRelation.source_id == source.id,
            ReferenceRelation.target_id == target.id,
            ReferenceRelation.deleted_at.is_(None),
        )
    )
    if exists is None:
        session.add(ReferenceRelation(type=body.type, source_id=source.id, target_id=target.id))
    session.commit()
    return _detail(session, principal, source)


def _related(session: Session, query: sa.Select[Any]) -> list[ReferenceRelated]:
    return [related(i) for i in session.scalars(query.order_by(ReferenceItem.natural_key))]


def _detail(session: Session, principal: Principal, item: ReferenceItem) -> ReferenceDetail:
    def targets(ltype: LinkType) -> sa.Select[Any]:
        return sa.select(ReferenceItem).where(
            ReferenceItem.id.in_(
                sa.select(ReferenceRelation.target_id).where(
                    ReferenceRelation.type == ltype,
                    ReferenceRelation.source_id == item.id,
                    ReferenceRelation.deleted_at.is_(None),
                )
            ),
            ReferenceItem.deleted_at.is_(None),
        )

    used_by = sa.select(ReferenceItem).where(
        ReferenceItem.id.in_(
            sa.select(ReferenceRelation.source_id).where(
                ReferenceRelation.type == LinkType.USES,
                ReferenceRelation.target_id == item.id,
                ReferenceRelation.deleted_at.is_(None),
            )
        ),
        ReferenceItem.deleted_at.is_(None),
    )
    mine = visible_incidents(session, principal)
    all_links = list(
        session.scalars(
            sa.select(ReferenceLink)
            .where(ReferenceLink.reference_id == item.id, ReferenceLink.deleted_at.is_(None))
            .order_by(ReferenceLink.created_at)
        )
    )
    shown = [x for x in all_links if x.incident_id in mine]
    hidden = len({x.incident_id for x in all_links} - mine)
    incidents = {
        i.id: i.code
        for i in session.scalars(
            sa.select(Incident).where(Incident.id.in_({x.incident_id for x in shown}))
        )
    }
    authors = dict(
        session.execute(
            sa.select(Principal.id, Principal.username).where(
                Principal.id.in_({x.created_by for x in shown})
            )
        ).all()
    )
    names: dict[object, SourceName] = {}
    for x in shown:
        o = session.get(Observation, x.source_id) if x.source_type == "observation" else None
        names[x.id] = SourceName(o.code, o.name) if o else SourceName(x.source_type.value, "")
    states = claim_states(session, ReviewKind.REFERENCE_LINK, [x.id for x in shown])
    base = to_out(session, principal, [item])[0]
    return ReferenceDetail(
        **base.model_dump(),
        uses=_related(session, targets(LinkType.USES)),
        used_by=_related(session, used_by),
        attributed_to=_related(session, targets(LinkType.ATTRIBUTED_TO)),
        linked_in=[
            IncidentLinkOut(
                incident=incidents[x.incident_id],
                link=x.code,
                type=x.type,
                source=names[x.id][0],
                source_name=names[x.id][1],
                review_state=states[x.id],
                created_by=authors[x.created_by],
                confidence=x.confidence,
                confidence_label=confidence_label(x.confidence),
            )
            for x in shown
        ],
        hidden_incidents=hidden,
        history=history(session, item),
    )


@router.get("/reference-data/{ref}")
def get_reference_item(
    ref: RefPath, principal: CurrentPrincipal, session: DbSession
) -> ReferenceDetail:
    """One item with what it uses, where your Incidents link to it, and its history.
    Incidents you cannot open are a count only."""
    return _detail(session, principal, find_item(session, ref))


@router.post("/reference-data/import")
def import_bundle(
    principal: CurrentPrincipal, session: DbSession, file: Annotated[UploadFile, File()]
) -> ImportOut:
    """Load an offline STIX 2.1 bundle (MITRE ATT&CK, CVEs). Idempotent. Leads and Admins."""
    require_editor(session, principal)
    raw = file.file.read(MAX_BUNDLE + 1)
    if len(raw) > MAX_BUNDLE:
        raise HTTPException(413, "Bundle is larger than 200 MB")
    try:
        counts, skipped = load_bundle(session, json.loads(raw), file.filename or "upload")
    except (json.JSONDecodeError, BundleError) as exc:
        raise HTTPException(422, str(exc)) from exc
    session.commit()
    return ImportOut(source=file.filename or "upload", counts=counts, skipped=skipped)
