from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, HTTPException, Query, status
from pydantic import BaseModel, ConfigDict

from imladris.server.auth import CurrentPrincipal, DbSession, Principal, PrincipalKind

router = APIRouter(tags=["principals"])


class PrincipalOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)

    username: str
    display_name: str
    kind: PrincipalKind
    is_admin: bool


class PrincipalHitOut(BaseModel):
    model_config = ConfigDict(from_attributes=True)

    username: str
    display_name: str
    kind: PrincipalKind


@router.get("/me")
def me(principal: CurrentPrincipal) -> PrincipalOut:
    """The signed-in Author."""
    return PrincipalOut.model_validate(principal)


@router.get("/principals")
def search_principals(
    session: DbSession,
    caller: CurrentPrincipal,
    q: Annotated[str, Query(min_length=1, max_length=200)],
) -> list[PrincipalHitOut]:
    """Humans who have signed in, matched by username or name, for adding as members.

    Humans only: Agent tokens cannot list people.
    """
    if caller.kind is not PrincipalKind.HUMAN:
        raise HTTPException(status.HTTP_403_FORBIDDEN, "Only humans can search for people")
    pattern = "%" + q.replace("\\", "\\\\").replace("%", "\\%").replace("_", "\\_") + "%"
    rows = session.scalars(
        sa.select(Principal)
        .where(
            Principal.kind == PrincipalKind.HUMAN,
            sa.or_(Principal.username.ilike(pattern), Principal.display_name.ilike(pattern)),
        )
        .order_by(Principal.username)
        .limit(20)
    )
    return [PrincipalHitOut.model_validate(p) for p in rows]
