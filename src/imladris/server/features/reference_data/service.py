import uuid
from collections.abc import Collection

import sqlalchemy as sa
from fastapi import HTTPException
from sqlalchemy.orm import Session

from imladris.server.audit import AuditEntry
from imladris.server.auth import Principal
from imladris.server.features.incidents.models import Membership, Role
from imladris.server.features.reference_data.models import (
    LinkType,
    ReferenceItem,
    ReferenceLink,
    ReferenceRelation,
    RefKind,
)
from imladris.server.features.reference_data.schemas import (
    HistoryOut,
    ReferenceOut,
    ReferenceRelated,
)


def require_editor(session: Session, principal: Principal) -> None:
    """Admins and Leads of any Incident edit Reference Data; others read it."""
    if principal.is_admin:
        return
    lead = session.scalar(
        sa.select(Membership.id)
        .where(
            Membership.principal_id == principal.id,
            Membership.role == Role.LEAD,
            Membership.deleted_at.is_(None),
        )
        .limit(1)
    )
    if lead is None:
        raise HTTPException(403, "Only a Lead or an Admin can change Reference Data")


def find_item(session: Session, ref: str, *, kind: RefKind | None = None) -> ReferenceItem:
    """Find by REF- code, ATT&CK id or CVE id."""
    query = sa.select(ReferenceItem).where(
        ReferenceItem.deleted_at.is_(None),
        sa.or_(ReferenceItem.code == ref, ReferenceItem.external_id == ref.upper()),
    )
    if kind is not None:
        query = query.where(ReferenceItem.kind == kind)
    found = session.scalar(query)
    if found is None:
        raise HTTPException(404, "Reference Data not found")
    return found


def related(item: ReferenceItem) -> ReferenceRelated:
    return ReferenceRelated(
        code=item.code, kind=item.kind, name=item.name, external_id=item.external_id
    )


def visible_incidents(session: Session, principal: Principal) -> set[uuid.UUID]:
    return set(
        session.scalars(
            sa.select(Membership.incident_id).where(
                Membership.principal_id == principal.id, Membership.deleted_at.is_(None)
            )
        )
    )


def incident_counts(
    session: Session, principal: Principal, ids: Collection[uuid.UUID]
) -> dict[uuid.UUID, int]:
    mine = visible_incidents(session, principal)
    out: dict[uuid.UUID, set[uuid.UUID]] = {}
    for rid, iid in session.execute(
        sa.select(ReferenceLink.reference_id, ReferenceLink.incident_id).where(
            ReferenceLink.reference_id.in_(ids), ReferenceLink.deleted_at.is_(None)
        )
    ):
        if iid in mine:
            out.setdefault(rid, set()).add(iid)
    return {k: len(v) for k, v in out.items()}


def to_out(
    session: Session, principal: Principal, items: list[ReferenceItem]
) -> list[ReferenceOut]:
    ids = [i.id for i in items]
    uses = dict(
        session.execute(
            sa.select(ReferenceRelation.source_id, sa.func.count())
            .where(
                ReferenceRelation.type == LinkType.USES,
                ReferenceRelation.source_id.in_(ids),
                ReferenceRelation.deleted_at.is_(None),
            )
            .group_by(ReferenceRelation.source_id)
        ).all()
    )
    updated = dict(
        session.execute(
            sa.select(AuditEntry.entity_id, sa.func.max(AuditEntry.occurred_at))
            .where(AuditEntry.entity_id.in_(ids))
            .group_by(AuditEntry.entity_id)
        ).all()
    )
    names = dict(
        session.execute(
            sa.select(Principal.id, Principal.username).where(
                Principal.id.in_({i.created_by for i in items})
            )
        ).all()
    )
    counts = incident_counts(session, principal, ids)
    return [
        ReferenceOut(
            code=i.code,
            kind=i.kind,
            name=i.name,
            external_id=i.external_id,
            description=i.description,
            attributes=i.attributes,
            updated_at=updated.get(i.id, i.created_at),
            created_by=names[i.created_by],
            attack_patterns=uses.get(i.id, 0),
            incidents=counts.get(i.id, 0),
        )
        for i in items
    ]


def history(session: Session, item: ReferenceItem) -> list[HistoryOut]:
    rows = session.execute(
        sa.select(AuditEntry, Principal.username)
        .join(Principal, Principal.id == AuditEntry.author_id)
        .where(AuditEntry.entity_id == item.id)
        .order_by(AuditEntry.occurred_at.desc(), AuditEntry.id.desc())
    )
    out: list[HistoryOut] = []
    for entry, username in rows:
        if entry.action == "update" and entry.before is not None and entry.after is not None:
            changed = sorted(
                k for k in entry.after if entry.after[k] != entry.before.get(k) and k != "id"
            )
            text = f"changed {', '.join(changed)}" if changed else "saved"
        elif entry.before is None:
            text = f"created {item.code}"
        else:
            text = entry.action
        out.append(HistoryOut(at=entry.occurred_at, by=username, text=text))
    return out
