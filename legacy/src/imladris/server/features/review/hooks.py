"""Every claim an Agent creates gets a `proposed` row in the same flush, so none can be missed."""

import uuid
from typing import Any

from sqlalchemy import event
from sqlalchemy.orm import Session

from imladris.server.audit import current_author
from imladris.server.auth import Principal, PrincipalKind
from imladris.server.features.review.kinds import REVIEWABLE
from imladris.server.features.review.models import ClaimReview, ReviewState


def _propose_agent_claims(session: Session, _ctx: Any, _instances: Any) -> None:
    author_id = current_author(session)
    if author_id is None or not session.new:
        return
    models = {k.model: kind for kind, k in REVIEWABLE.items()}
    claims = [o for o in session.new if type(o) in models]
    if not claims:
        return
    with session.no_autoflush:
        author = session.get(Principal, author_id)
    if author is None or author.kind is not PrincipalKind.AGENT:
        return
    for claim in claims:
        if claim.id is None:
            claim.id = uuid.uuid4()
        session.add(
            ClaimReview(
                incident_id=claim.incident_id,
                claim_kind=models[type(claim)],
                claim_id=claim.id,
                state=ReviewState.PROPOSED,
                created_by=author_id,
            )
        )


def install() -> None:
    if not event.contains(Session, "before_flush", _propose_agent_claims):
        event.listen(Session, "before_flush", _propose_agent_claims)
