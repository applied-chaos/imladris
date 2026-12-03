import uuid
from collections.abc import Iterable
from typing import Any

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.audit import AuditEntry
from imladris.server.features.observations.models import Observation

_NOUNS = {
    "observation": "Observation",
    "relationship": "Relationship",
    "citation": "Citation",
    "claim_review": "Review of",
    "observation_merge": "Merge",
}
# Columns that are plumbing, not something an Analyst changed.
_HIDDEN = {
    "id",
    "incident_id",
    "created_at",
    "created_by",
    "deleted_at",
    "deleted_by",
    "merged_into_id",
    "natural_key",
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
}


def _text(snapshot: dict[str, Any] | None, key: str) -> sa.ColumnElement[str]:
    return sa.type_coerce(AuditEntry.after if snapshot is None else snapshot, sa.JSON)[key].as_string()


def related_filter(session: Session, observation: Observation) -> sa.ColumnElement[bool]:
    """Audit rows of the Observation and of the records that touch it, past or present."""
    me = str(observation.id)

    def holds(column: sa.ColumnElement[Any], *keys: str) -> sa.ColumnElement[bool]:
        return sa.or_(*(column[k].astext == me for k in keys))

    def anywhere(*keys: str) -> sa.ColumnElement[bool]:
        return sa.or_(holds(AuditEntry.after, *keys), holds(AuditEntry.before, *keys))

    edges = {
        str(i)
        for i in session.scalars(
            sa.select(AuditEntry.entity_id)
            .where(
                AuditEntry.incident_id == observation.incident_id,
                AuditEntry.entity_type == "relationship",
                anywhere("source_id", "target_id"),
            )
            .distinct()
        )
    }
    claims = [me, *sorted(edges)]
    return sa.or_(
        sa.and_(AuditEntry.entity_type == "observation", AuditEntry.entity_id == observation.id),
        sa.and_(
            AuditEntry.entity_type == "relationship",
            AuditEntry.entity_id.in_([uuid.UUID(e) for e in edges]),
        ),
        sa.and_(
            AuditEntry.entity_type.in_(["citation", "claim_review"]),
            sa.or_(
                AuditEntry.after["claim_id"].astext.in_(claims),
                AuditEntry.before["claim_id"].astext.in_(claims),
            ),
        ),
        sa.and_(
            AuditEntry.entity_type == "observation_merge", anywhere("survivor_id", "absorbed_id")
        ),
    )
