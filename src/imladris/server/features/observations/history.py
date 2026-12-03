import sqlalchemy as sa
from pydantic import BaseModel, Field
from sqlalchemy.orm import Session

from imladris.server.audit import AuditEntry
from imladris.server.auth import Principal
from imladris.server.features.incidents.access import IncidentAccess
from imladris.server.features.incidents.audit_masks import apply_masks, masked
from imladris.server.features.observations.models import Observation

_NOUNS = {
    "observation": "Observation",
    "relationship": "Relationship",
    "citation": "Citation",
    "claim_review": "Review",
    "observation_merge": "Merge",
}
_VERBS = {"create": "created", "update": "edited", "delete": "deleted", "restore": "restored"}
_MOVES = ("source_id", "target_id", "claim_id")
# Columns that are plumbing: ids, authorship, and values shown elsewhere.
_HIDDEN = frozenset(
    {
        "id",
        "incident_id",
        "created_at",
        "created_by",
        "deleted_at",
        "deleted_by",
        "merged_into_id",
        "natural_key",
        "name",
        "claim_id",
        "claim_kind",
        "duplicate_of_id",
        "survivor_id",
        "absorbed_id",
        "evidence_id",
        "source_id",
        "target_id",
        "reversed_by",
        "reviewed_by",
        "moved",
    }
)


class HistoryChange(BaseModel):
    field: str
    before: str
    after: str


class HistoryEntryOut(BaseModel):
    id: int = Field(description="Audit log id; stable, so usable as a key")
    occurred_at: str
    author: str
    subject: str = Field(description="What changed, e.g. `Observation HO-001`")
    action: str = Field(description="created, edited, merged, unmerged, moved, reversed ...")
    changes: list[HistoryChange]


class ObservationHistoryOut(BaseModel):
    total: int
    entries: list[HistoryEntryOut]
    next_cursor: int | None = Field(description="Pass as `cursor` for the next page")


def _show(value: object) -> str:
    return (
        ""
        if value is None
        else ", ".join(map(str, value))
        if isinstance(value, list)
        else str(value)
    )


def _flat(snapshot: dict[str, object] | None) -> dict[str, str]:
    out: dict[str, str] = {}
    for key, value in (snapshot or {}).items():
        if key == "attributes" and isinstance(value, dict):
            out.update({k: _show(v) for k, v in value.items()})
        elif key not in _HIDDEN:
            out[key] = _show(value)
    return out


def _changes(
    before: dict[str, object] | None, after: dict[str, object] | None
) -> list[HistoryChange]:
    was, now = _flat(before), _flat(after)
    return [
        HistoryChange(field=k, before=was.get(k, ""), after=now.get(k, ""))
        for k in {**now, **was}
        if was.get(k, "") != now.get(k, "")
    ]


def _action(entry: AuditEntry, before: dict[str, object], after: dict[str, object]) -> str:
    if entry.action != "update":
        return _VERBS[entry.action]
    if entry.entity_type == "observation" and before.get("merged_into_id") != after.get(
        "merged_into_id"
    ):
        return "merged" if after.get("merged_into_id") else "unmerged"
    if entry.entity_type == "observation_merge" and after.get("reversed_at"):
        return "reversed"
    if any(before.get(k) != after.get(k) for k in _MOVES):
        return "moved"
    return _VERBS["update"]


def _subject(entry: AuditEntry, after: dict[str, object]) -> str:
    code = after.get("code")
    noun = _NOUNS.get(entry.entity_type, entry.entity_type)
    return f"{noun} {code}" if isinstance(code, str) else noun


def _entry(
    entry: AuditEntry,
    author: str,
    before: dict[str, object] | None,
    after: dict[str, object] | None,
) -> HistoryEntryOut:
    return HistoryEntryOut(
        id=entry.id,
        occurred_at=entry.occurred_at.isoformat(),
        author=author,
        subject=_subject(entry, after or {}),
        action=_action(entry, before or {}, after or {}),
        changes=_changes(before, after),
    )


def _touching(session: Session, observation: Observation) -> sa.ColumnElement[bool]:
    """Audit rows of the Observation and of the records that touch it, past or present."""
    me = str(observation.id)

    def anywhere(*keys: str) -> sa.ColumnElement[bool]:
        return sa.or_(
            *(
                col[k].as_string() == me
                for col in (AuditEntry.after, AuditEntry.before)
                for k in keys
            )
        )

    edges = list(
        session.scalars(
            sa.select(AuditEntry.entity_id)
            .where(
                AuditEntry.incident_id == observation.incident_id,
                AuditEntry.entity_type == "relationship",
                anywhere("source_id", "target_id"),
            )
            .distinct()
        )
    )
    claims = [me, *(str(e) for e in edges)]
    return sa.or_(
        sa.and_(AuditEntry.entity_type == "observation", AuditEntry.entity_id == observation.id),
        sa.and_(AuditEntry.entity_type == "relationship", AuditEntry.entity_id.in_(edges)),
        sa.and_(
            AuditEntry.entity_type.in_(["citation", "claim_review"]),
            sa.or_(
                AuditEntry.after["claim_id"].as_string().in_(claims),
                AuditEntry.before["claim_id"].as_string().in_(claims),
            ),
        ),
        sa.and_(
            AuditEntry.entity_type == "observation_merge", anywhere("survivor_id", "absorbed_id")
        ),
    )


def observation_history(
    session: Session,
    access: IncidentAccess,
    observation: Observation,
    *,
    limit: int,
    cursor: int | None,
) -> ObservationHistoryOut:
    scope = sa.and_(
        AuditEntry.incident_id == observation.incident_id, _touching(session, observation)
    )
    total = session.scalar(sa.select(sa.func.count()).select_from(AuditEntry).where(scope)) or 0
    page = sa.select(AuditEntry, Principal.username).join(
        Principal, Principal.id == AuditEntry.author_id
    )
    page = page.where(scope, AuditEntry.id < cursor) if cursor else page.where(scope)
    rows = session.execute(page.order_by(AuditEntry.id.desc()).limit(limit + 1)).all()
    shown = rows[:limit]
    cut = apply_masks(session, access, [e for e, _ in shown])
    return ObservationHistoryOut(
        total=total,
        entries=[
            _entry(
                e,
                author,
                masked(e.before, cut[e.id].keep) if e.id in cut else e.before,
                masked(e.after, cut[e.id].keep) if e.id in cut else e.after,
            )
            for e, author in shown
        ],
        next_cursor=shown[-1][0].id if len(rows) > limit else None,
    )
