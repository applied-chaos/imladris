import uuid
from dataclasses import dataclass
from datetime import datetime

from sqlalchemy.orm import Session

from imladris.server.features.citations.claims import CLAIM_KINDS, ClaimKind
from imladris.server.features.findings.schemas import NodeKey
from imladris.server.features.incidents.models import Incident
from imladris.server.features.review.models import ReviewKind

REVIEWABLE: dict[ReviewKind, ClaimKind] = {
    k.review_kind: k for k in CLAIM_KINDS if k.review_kind is not None
}


@dataclass(frozen=True)
class Claim:
    kind: ReviewKind
    id: uuid.UUID
    code: str
    text: str
    confidence: int | None
    author_id: uuid.UUID
    created_at: datetime

    @property
    def key(self) -> NodeKey:
        return (self.kind.value, self.id)


def load_claims(session: Session, incident: Incident, code: str | None = None) -> list[Claim]:
    out: list[Claim] = []
    for kind, descriptor in REVIEWABLE.items():
        if code is not None and code.partition("-")[0] not in descriptor.prefixes:
            continue
        ids = descriptor.ids(session, incident.id, code)
        out.extend(
            Claim(
                kind=kind,
                id=i,
                code=c.code,
                text=c.summary,
                confidence=c.confidence,
                author_id=c.author_id,
                created_at=c.created_at,
            )
            for i, c in descriptor.describe(session, ids).items()
        )
    return out
