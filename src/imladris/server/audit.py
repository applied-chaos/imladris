"""Append-only audit of every change to every record (ADR 0002).

Models opt in by inheriting `Audited` (or `Record`, which adds Author and
tombstone columns). Session events then write one `audit_log` row per
inserted, updated, soft-deleted or restored object in the same transaction,
so a change cannot be committed without its audit entry.
"""

import enum
import uuid
from datetime import UTC, datetime
from typing import Any, ClassVar

import sqlalchemy as sa
from sqlalchemy import event, inspect
from sqlalchemy.dialects.postgresql import JSONB
from sqlalchemy.orm import Mapped, ORMExecuteState, Session, mapped_column

from imladris.server.db import Base

_AUTHOR_KEY = "imladris.author_id"


class AuditError(RuntimeError):
    pass


def utcnow() -> datetime:
    return datetime.now(UTC)


def set_author(session: Session, principal_id: uuid.UUID) -> None:
    """Name the Author of every change flushed by this session from now on."""
    session.info[_AUTHOR_KEY] = principal_id


def current_author(session: Session) -> uuid.UUID | None:
    author: uuid.UUID | None = session.info.get(_AUTHOR_KEY)
    return author


class Audited:
    """Mixin: changes are audited and hard deletes are refused."""

    # Name of the attribute holding the owning Incident's id, if any.
    __audit_incident_attr__: ClassVar[str | None] = None

    id: Mapped[uuid.UUID]


class Record(Audited):
    """Audited record with an Author and a soft-delete tombstone."""

    created_at: Mapped[datetime] = mapped_column(default=utcnow)
    created_by: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("principal.id"))
    deleted_at: Mapped[datetime | None] = mapped_column(default=None)
    deleted_by: Mapped[uuid.UUID | None] = mapped_column(
        sa.ForeignKey("principal.id"), default=None
    )

    @property
    def is_deleted(self) -> bool:
        return self.deleted_at is not None

    def soft_delete(self) -> None:
        self.deleted_at = utcnow()


class AuditEntry(Base):
    __tablename__ = "audit_log"

    id: Mapped[int] = mapped_column(sa.BigInteger, sa.Identity(), primary_key=True)
    occurred_at: Mapped[datetime]
    author_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("principal.id"))
    incident_id: Mapped[uuid.UUID | None]
    entity_type: Mapped[str]
    entity_id: Mapped[uuid.UUID]
    action: Mapped[str]
    before: Mapped[dict[str, Any] | None] = mapped_column(JSONB)
    after: Mapped[dict[str, Any] | None] = mapped_column(JSONB)


def _jsonable(value: object) -> object:
    if isinstance(value, uuid.UUID):
        return str(value)
    if isinstance(value, datetime):
        return value.isoformat()
    if isinstance(value, enum.Enum):
        return value.value
    return value


def _snapshot(obj: Audited, *, before: bool) -> dict[str, Any]:
    state = inspect(obj)
    out: dict[str, Any] = {}
    for attr in state.mapper.column_attrs:
        value = getattr(obj, attr.key)
        if before:
            history = state.attrs[attr.key].history
            if history.deleted:
                value = history.deleted[0]
        out[attr.key] = _jsonable(value)
    return out


def _incident_id(obj: Audited) -> uuid.UUID | None:
    attr = type(obj).__audit_incident_attr__
    return getattr(obj, attr) if attr else None


def _action(obj: Audited) -> str:
    if isinstance(obj, Record):
        history = inspect(obj).attrs["deleted_at"].history
        if history.added and history.added[0] is not None:
            return "delete"
        if history.deleted and history.deleted[0] is not None:
            return "restore"
    return "update"


def _changed(session: Session) -> tuple[list[Audited], list[Audited]]:
    new = [o for o in session.new if isinstance(o, Audited)]
    dirty = [
        o
        for o in session.dirty
        if isinstance(o, Audited) and session.is_modified(o, include_collections=False)
    ]
    return new, dirty


@event.listens_for(Session, "before_flush")
def _before_flush(session: Session, _ctx: object, _instances: object) -> None:
    if any(isinstance(o, Audited) for o in session.deleted):
        raise AuditError("Audited records are never hard-deleted; use soft_delete()")
    new, dirty = _changed(session)
    if not (new or dirty):
        return
    author = current_author(session)
    if author is None:
        raise AuditError("No Author set on the session; call set_author() first")
    for obj in new:
        if isinstance(obj, Record) and obj.created_by is None:
            obj.created_by = author
    for obj in dirty:
        if isinstance(obj, Record) and _action(obj) == "delete":
            obj.deleted_by = author


@event.listens_for(Session, "after_flush")
def _after_flush(session: Session, _ctx: object) -> None:
    new, dirty = _changed(session)
    now = utcnow()
    author = current_author(session)
    rows = [
        {
            "occurred_at": now,
            "author_id": author,
            "incident_id": _incident_id(obj),
            "entity_type": type(obj).__tablename__,  # type: ignore[attr-defined]
            "entity_id": obj.id,
            "action": action,
            "before": before,
            "after": _snapshot(obj, before=False),
        }
        for obj, action, before in [
            *((o, "create", None) for o in new),
            *((o, _action(o), _snapshot(o, before=True)) for o in dirty),
        ]
    ]
    if rows:
        session.connection().execute(sa.insert(AuditEntry), rows)


@event.listens_for(Session, "do_orm_execute")
def _refuse_bulk_dml(state: ORMExecuteState) -> None:
    if not (state.is_update or state.is_delete):
        return
    mapper = state.bind_mapper
    if mapper is not None and issubclass(mapper.class_, Audited):
        raise AuditError("Bulk UPDATE/DELETE bypasses the audit log; change objects instead")
