import uuid
from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Path, Query
from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.auth import CurrentPrincipal, DbSession, Principal
from imladris.server.features.reference_data.models import (
    ProposalAction,
    ProposalState,
    ReferenceItem,
    ReferenceProposal,
    RefKind,
)
from imladris.server.features.reference_data.schemas import (
    ProposalIn,
    ProposalOut,
    ReferenceIn,
    ReferencePatch,
    RejectIn,
)
from imladris.server.features.reference_data.service import (
    apply_create,
    apply_patch,
    can_edit,
    can_propose,
    find_item,
    require_editor,
)

router = APIRouter(tags=["reference-data"])
ProposalPath = Annotated[uuid.UUID, Path()]


def _out(session: Session, items: list[ReferenceProposal]) -> list[ProposalOut]:
    ids = {i for p in items for i in (p.reference_id, p.result_id) if i is not None}
    refs = {
        r.id: r for r in session.scalars(sa.select(ReferenceItem).where(ReferenceItem.id.in_(ids)))
    }
    people = {
        pid: name
        for pid, name in session.execute(
            sa.select(Principal.id, Principal.username).where(
                Principal.id.in_(
                    {p.created_by for p in items}
                    | {p.reviewed_by for p in items if p.reviewed_by is not None}
                )
            )
        ).all()
    }
    out: list[ProposalOut] = []
    for p in items:
        target_id = p.result_id or p.reference_id
        target = refs.get(target_id) if target_id else None
        if target is not None:
            kind, name = target.kind, target.name
        else:
            kind, name = RefKind(p.payload["kind"]), p.payload["name"]
        out.append(
            ProposalOut(
                id=p.id,
                action=p.action,
                state=p.state,
                kind=kind,
                name=name,
                reference=target.code if target else None,
                change=p.payload,
                proposed_by=people[p.created_by],
                proposed_at=p.created_at,
                reviewed_by=people.get(p.reviewed_by) if p.reviewed_by else None,
                reason=p.reason,
            )
        )
    return out


def _find(session: Session, proposal_id: uuid.UUID) -> ReferenceProposal:
    found = session.scalar(
        sa.select(ReferenceProposal).where(
            ReferenceProposal.id == proposal_id, ReferenceProposal.deleted_at.is_(None)
        )
    )
    if found is None:
        raise HTTPException(404, "Proposal not found")
    return found


@router.post("/reference-data/proposals", status_code=201)
def propose(body: ProposalIn, principal: CurrentPrincipal, session: DbSession) -> ProposalOut:
    """An Analyst proposes adding or changing an item; a Lead or Admin reviews it. Leads and
    Admins change Reference Data directly and are refused here."""
    if can_edit(session, principal):
        raise HTTPException(409, "You can change Reference Data directly")
    if not can_propose(session, principal):
        raise HTTPException(403, "Only an Analyst, Lead or Admin can propose Reference Data")
    if body.create is not None:
        proposal = ReferenceProposal(
            action=body.action,
            payload=body.create.model_dump(mode="json", exclude_none=True),
            state=ProposalState.PROPOSED,
        )
    elif body.edit is not None and body.reference is not None:
        item = find_item(session, body.reference)
        proposal = ReferenceProposal(
            action=body.action,
            reference_id=item.id,
            payload=body.edit.model_dump(mode="json", exclude_unset=True),
            state=ProposalState.PROPOSED,
        )
    else:
        raise HTTPException(422, "Nothing proposed")
    session.add(proposal)
    session.commit()
    return _out(session, [proposal])[0]


@router.get("/reference-data/proposals")
def list_proposals(
    principal: CurrentPrincipal,
    session: DbSession,
    state: Annotated[ProposalState | None, Query()] = None,
) -> list[ProposalOut]:
    """Proposals awaiting review, newest first. Leads and Admins see all; others their own."""
    query = sa.select(ReferenceProposal).where(ReferenceProposal.deleted_at.is_(None))
    if state:
        query = query.where(ReferenceProposal.state == state)
    if not can_edit(session, principal):
        query = query.where(ReferenceProposal.created_by == principal.id)
    items = list(session.scalars(query.order_by(ReferenceProposal.created_at.desc())))
    return _out(session, items)


@router.post("/reference-data/proposals/{proposal_id}/accept")
def accept_proposal(
    proposal_id: ProposalPath, principal: CurrentPrincipal, session: DbSession
) -> ProposalOut:
    """Apply the proposed change to Reference Data."""
    require_editor(session, principal)
    proposal = _find(session, proposal_id)
    if proposal.state != ProposalState.PROPOSED:
        raise HTTPException(409, f"Already {proposal.state.value}")
    if proposal.action == ProposalAction.CREATE:
        proposal.result_id = apply_create(session, ReferenceIn.model_validate(proposal.payload)).id
    elif proposal.reference_id is not None:
        apply_patch(
            session,
            session.get_one(ReferenceItem, proposal.reference_id),
            ReferencePatch.model_validate(proposal.payload),
        )
    proposal.state = ProposalState.ACCEPTED
    proposal.reviewed_by = principal.id
    proposal.reviewed_at = utcnow()
    session.commit()
    return _out(session, [proposal])[0]


@router.post("/reference-data/proposals/{proposal_id}/reject")
def reject_proposal(
    proposal_id: ProposalPath, body: RejectIn, principal: CurrentPrincipal, session: DbSession
) -> ProposalOut:
    require_editor(session, principal)
    proposal = _find(session, proposal_id)
    if proposal.state != ProposalState.PROPOSED:
        raise HTTPException(409, f"Already {proposal.state.value}")
    proposal.state = ProposalState.REJECTED
    proposal.reviewed_by = principal.id
    proposal.reviewed_at = utcnow()
    proposal.reason = body.reason
    session.commit()
    return _out(session, [proposal])[0]
