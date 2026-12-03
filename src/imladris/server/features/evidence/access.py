import uuid
from collections import defaultdict
from collections.abc import Collection

import sqlalchemy as sa
from fastapi import HTTPException, status
from sqlalchemy.orm import Session

from imladris.server.auth import Principal
from imladris.server.features.evidence.models import Evidence, EvidenceNamedMember
from imladris.server.features.incidents.access import IncidentAccess


def named_members(
    session: Session, evidence_ids: Collection[uuid.UUID]
) -> dict[uuid.UUID, dict[uuid.UUID, str]]:
    """Restricted items among `evidence_ids`, each with its active named members by id."""
    named: dict[uuid.UUID, dict[uuid.UUID, str]] = defaultdict(dict)
    for evidence_id, principal_id, username in session.execute(
        sa.select(EvidenceNamedMember.evidence_id, Principal.id, Principal.username)
        .join(Principal, Principal.id == EvidenceNamedMember.principal_id)
        .where(
            EvidenceNamedMember.evidence_id.in_(evidence_ids),
            EvidenceNamedMember.deleted_at.is_(None),
        )
        .order_by(Principal.username)
    ):
        named[evidence_id][principal_id] = username
    return dict(named)


def restricted_among(session: Session, evidence_ids: Collection[uuid.UUID]) -> set[uuid.UUID]:
    """Those of `evidence_ids` that are Restricted, whoever is asking."""
    return set(named_members(session, evidence_ids))


def restricted_ids(session: Session, incident_id: uuid.UUID) -> set[uuid.UUID]:
    """Every Restricted item in the Incident, whoever is asking."""
    return set(
        session.scalars(
            sa.select(EvidenceNamedMember.evidence_id).where(
                EvidenceNamedMember.incident_id == incident_id,
                EvidenceNamedMember.deleted_at.is_(None),
            )
        )
    )


def hidden_from(session: Session, access: IncidentAccess) -> set[uuid.UUID]:
    """Restricted items in the Incident whose content the caller may not see."""
    return hidden_among(session, access.principal, restricted_ids(session, access.incident.id))


def hidden_among(
    session: Session, principal: Principal, evidence_ids: Collection[uuid.UUID]
) -> set[uuid.UUID]:
    """Those of `evidence_ids` that are Restricted and do not name `principal`."""
    return {
        evidence_id
        for evidence_id, who in named_members(session, evidence_ids).items()
        if principal.id not in who
    }


def active_named_rows(session: Session, evidence_id: uuid.UUID) -> list[EvidenceNamedMember]:
    return list(
        session.scalars(
            sa.select(EvidenceNamedMember).where(
                EvidenceNamedMember.evidence_id == evidence_id,
                EvidenceNamedMember.deleted_at.is_(None),
            )
        )
    )


def may_see_content(session: Session, access: IncidentAccess, evidence: Evidence) -> bool:
    named = named_members(session, [evidence.id]).get(evidence.id)
    return named is None or access.principal.id in named


def require_content(session: Session, access: IncidentAccess, evidence: Evidence) -> None:
    if not may_see_content(session, access, evidence):
        raise HTTPException(
            status.HTTP_403_FORBIDDEN, "Restricted Evidence: only named members may see its content"
        )
