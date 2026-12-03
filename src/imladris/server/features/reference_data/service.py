import uuid
from collections.abc import Collection

import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.audit import AuditEntry
from imladris.server.auth import Principal, usernames
from imladris.server.codes import next_code
from imladris.server.features.incidents.models import Membership, Role
from imladris.server.features.reference_data.models import (
    CODE_PREFIX,
    LinkType,
    ReferenceItem,
    ReferenceLink,
    ReferenceRelation,
    RefKind,
)
from imladris.server.features.reference_data.schemas import (
    APPLIES,
    HistoryOut,
    ReferenceIn,
    ReferenceOut,
    ReferencePatch,
    ReferenceRelated,
)


def _holds_role(session: Session, principal: Principal, roles: tuple[Role, ...]) -> bool:
    return (
        session.scalar(
            sa.select(Membership.id)
            .where(
                Membership.principal_id == principal.id,
                Membership.role.in_(roles),
                Membership.deleted_at.is_(None),
            )
            .limit(1)
        )
        is not None
    )


def can_edit(session: Session, principal: Principal) -> bool:
    """Admins and Leads of any Incident edit Reference Data directly."""
    return principal.is_admin or _holds_role(session, principal, (Role.LEAD,))


def can_propose(session: Session, principal: Principal) -> bool:
    """Analysts of any Incident propose changes for a Lead or Admin to review."""
    return not can_edit(session, principal) and _holds_role(session, principal, (Role.ANALYST,))


def require_editor(session: Session, principal: Principal) -> None:
    if not can_edit(session, principal):
        raise HTTPException(
            status.HTTP_403_FORBIDDEN, "Only a Lead or an Admin can change Reference Data directly"
        )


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
        raise HTTPException(status.HTTP_404_NOT_FOUND, "Reference Data not found")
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
    names = usernames(session, {i.created_by for i in items})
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


def natural_key(name: str, external_id: str | None) -> str:
    return external_id or name.lower()


def ensure_free(
    session: Session, kind: RefKind, key: str, *, other_than: uuid.UUID | None = None
) -> None:
    query = sa.select(ReferenceItem.code).where(
        ReferenceItem.kind == kind,
        ReferenceItem.natural_key == key,
        ReferenceItem.deleted_at.is_(None),
    )
    if other_than is not None:
        query = query.where(ReferenceItem.id != other_than)
    code = session.scalar(query)
    if code:
        raise HTTPException(status.HTTP_409_CONFLICT, f"Already in Reference Data as {code}")


def apply_create(session: Session, body: ReferenceIn) -> ReferenceItem:
    key = natural_key(body.name, body.external_id)
    ensure_free(session, body.kind, key)
    prefix, width = CODE_PREFIX[body.kind]
    item = ReferenceItem(
        kind=body.kind,
        code=next_code(session, prefix, width=width),
        natural_key=key,
        external_id=body.external_id,
        name=body.name,
        description=body.description,
        attributes=body.attributes.model_dump(mode="json", exclude_none=True),
    )
    session.add(item)
    session.flush()
    return item


def apply_patch(session: Session, item: ReferenceItem, body: ReferencePatch) -> None:
    if body.name is not None and body.name != item.name:
        if item.kind == RefKind.VULNERABILITY:
            raise HTTPException(
                status.HTTP_422_UNPROCESSABLE_CONTENT, "A Vulnerability is named by its CVE id"
            )
        ensure_free(
            session, item.kind, natural_key(body.name, item.external_id), other_than=item.id
        )
        item.name = body.name
        if item.external_id is None:
            item.natural_key = body.name.lower()
    if body.description is not None:
        item.description = body.description
    if body.attributes is not None:
        given = body.attributes.model_dump(mode="json", exclude_none=True)
        foreign = sorted(set(given) - APPLIES[item.kind])
        if foreign:
            raise HTTPException(
                status.HTTP_422_UNPROCESSABLE_CONTENT,
                f"A {item.kind.value} has no {', '.join(foreign)}",
            )
        item.attributes = {**item.attributes, **given}
    session.flush()
