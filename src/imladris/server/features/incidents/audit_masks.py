from collections.abc import Callable, Collection
from dataclasses import dataclass

from sqlalchemy.orm import Session

from imladris.server.audit import AuditEntry
from imladris.server.features.incidents.access import IncidentAccess

Hidden = Callable[[Session, IncidentAccess, list[AuditEntry]], Collection[int]]


@dataclass(frozen=True)
class AuditMask:
    """Entries of one entity type whose snapshots are cut down to `keep` for some readers."""

    hidden: Hidden
    keep: frozenset[str]


_masks: dict[str, AuditMask] = {}


def audit_mask(entity_type: str, hidden: Hidden, keep: Collection[str] = ()) -> None:
    """Register which audit entries of `entity_type` the caller may only see in part.

    `hidden` returns the ids of entries to cut down; only the `keep` fields stay.
    """
    _masks[entity_type] = AuditMask(hidden, frozenset(keep))


def apply_masks(
    session: Session, access: IncidentAccess, entries: list[AuditEntry]
) -> dict[int, AuditMask]:
    cut: dict[int, AuditMask] = {}
    for entity_type, mask in _masks.items():
        group = [e for e in entries if e.entity_type == entity_type]
        if group:
            cut.update({i: mask for i in mask.hidden(session, access, group)})
    return cut


def masked(snapshot: dict[str, object] | None, keep: Collection[str]) -> dict[str, object] | None:
    return None if snapshot is None else {k: v for k, v in snapshot.items() if k in keep}


__all__ = ["AuditMask", "apply_masks", "audit_mask", "masked"]
