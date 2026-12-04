import uuid
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, Query
from sqlalchemy.orm import Mapped, Session, aliased

from imladris.server.auth import DbSession
from imladris.server.features.events.models import Event
from imladris.server.features.evidence.models import Evidence, EvidenceNamedMember
from imladris.server.features.findings.models import Finding
from imladris.server.features.imports.models import ImportBatch
from imladris.server.features.incidents.access import AsViewer, IncidentAccess
from imladris.server.features.observations.models import Observation, Relationship
from imladris.server.features.search.schemas import HitKind, SearchHit, SearchResults
from imladris.server.features.verdicts.models import Verdict

router = APIRouter(prefix="/incidents/{incident_code}", tags=["search"])

PER_KIND = 8


def _contains(column: Mapped[str], q: str) -> sa.ColumnElement[bool]:
    return column.icontains(q, autoescape=True)


def _evidence_hits(
    session: Session, access: IncidentAccess, q: str, base: str, limit: int
) -> list[SearchHit]:
    named: dict[uuid.UUID, set[uuid.UUID]] = {}
    for evidence_id, principal_id in session.execute(
        sa.select(EvidenceNamedMember.evidence_id, EvidenceNamedMember.principal_id).where(
            EvidenceNamedMember.incident_id == access.incident.id,
            EvidenceNamedMember.deleted_at.is_(None),
        )
    ):
        named.setdefault(evidence_id, set()).add(principal_id)
    hits: list[SearchHit] = []
    rows = session.scalars(
        sa.select(Evidence)
        .where(
            Evidence.incident_id == access.incident.id,
            Evidence.deleted_at.is_(None),
            sa.or_(
                _contains(Evidence.code, q),
                _contains(Evidence.title, q),
                Evidence.sha256.startswith(q.lower(), autoescape=True),
            ),
        )
        .order_by(Evidence.code)
    )
    for item in rows:
        members = named.get(item.id)
        may_see = members is None or access.principal.id in members
        # A Restricted item answers to its code only: title and hash must not confirm content.
        if not may_see and q.lower() not in item.code.lower():
            continue
        hits.append(
            SearchHit(
                kind=HitKind.EVIDENCE,
                code=item.code,
                title=item.title if may_see else None,
                path=f"{base}/evidence/{item.code}",
            )
        )
        if len(hits) == limit:
            break
    return hits


def search_incident(session: Session, access: IncidentAccess, q: str) -> list[SearchHit]:
    iid = access.incident.id
    base = f"/incidents/{access.incident.code}"
    hits: list[SearchHit] = []

    def add(kind: HitKind, rows: list[tuple[str, str | None, str]]) -> None:
        hits.extend(SearchHit(kind=kind, code=c, title=t, path=f"{base}/{p}") for c, t, p in rows)

    add(
        HitKind.OBSERVATION,
        [
            (o.code, o.name, f"observations/{o.code}")
            for o in session.scalars(
                sa.select(Observation)
                .where(
                    Observation.incident_id == iid,
                    Observation.deleted_at.is_(None),
                    Observation.merged_into_id.is_(None),
                    sa.or_(
                        _contains(Observation.code, q),
                        _contains(Observation.name, q),
                        _contains(Observation.natural_key, q),
                    ),
                )
                .order_by(Observation.code)
                .limit(PER_KIND)
            )
        ],
    )
    source = aliased(Observation)
    add(
        HitKind.RELATIONSHIP,
        [
            (r.code, r.type, f"observations/{source_code}")
            for r, source_code in session.execute(
                sa.select(Relationship, source.code)
                .join(source, source.id == Relationship.source_id)
                .where(
                    Relationship.incident_id == iid,
                    Relationship.deleted_at.is_(None),
                    sa.or_(_contains(Relationship.code, q), _contains(Relationship.type, q)),
                )
                .order_by(Relationship.code)
                .limit(PER_KIND)
            )
        ],
    )
    add(
        HitKind.EVENT,
        [
            (e.code, e.description, "timeline")
            for e in session.scalars(
                sa.select(Event)
                .where(
                    Event.incident_id == iid,
                    Event.deleted_at.is_(None),
                    sa.or_(_contains(Event.code, q), _contains(Event.description, q)),
                )
                .order_by(Event.code)
                .limit(PER_KIND)
            )
        ],
    )
    add(
        HitKind.FINDING,
        [
            (f.code, f.statement, f"findings/{f.code}")
            for f in session.scalars(
                sa.select(Finding)
                .where(
                    Finding.incident_id == iid,
                    Finding.deleted_at.is_(None),
                    sa.or_(_contains(Finding.code, q), _contains(Finding.statement, q)),
                )
                .order_by(Finding.code)
                .limit(PER_KIND)
            )
        ],
    )
    add(
        HitKind.VERDICT,
        [
            (v.code, v.verdict.value, f"observations/{observation_code}")
            for v, observation_code in session.execute(
                sa.select(Verdict, Observation.code)
                .join(Observation, Observation.id == Verdict.observation_id)
                .where(
                    Verdict.incident_id == iid,
                    Verdict.deleted_at.is_(None),
                    _contains(Verdict.code, q),
                )
                .order_by(Verdict.code)
                .limit(PER_KIND)
            )
        ],
    )
    hits.extend(_evidence_hits(session, access, q, base, PER_KIND))
    add(
        HitKind.IMPORT,
        [
            (i.code, i.source, f"imports/{i.code}")
            for i in session.scalars(
                sa.select(ImportBatch)
                .where(
                    ImportBatch.incident_id == iid,
                    ImportBatch.deleted_at.is_(None),
                    sa.or_(_contains(ImportBatch.code, q), _contains(ImportBatch.source, q)),
                )
                .order_by(ImportBatch.code)
                .limit(PER_KIND)
            )
        ],
    )
    return hits


@router.get("/search")
def search(
    access: AsViewer,
    session: DbSession,
    q: Annotated[str, Query(max_length=200)] = "",
) -> SearchResults:
    """Find records in this Incident by code, title or name, Evidence hash prefix, or Observation
    value. Restricted Evidence matches by code only, and its title is withheld from members who
    are not named."""
    needle = q.strip()
    return SearchResults(hits=search_incident(session, access, needle) if needle else [])
