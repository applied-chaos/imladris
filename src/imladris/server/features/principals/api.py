from typing import Annotated

import sqlalchemy as sa
from fastapi import APIRouter, Query
from pydantic import BaseModel

from imladris.server.auth import CurrentPrincipal, DbSession, Principal, PrincipalKind

router = APIRouter(tags=["principals"])


class PrincipalOut(BaseModel):
    username: str
    display_name: str
    kind: PrincipalKind
    is_admin: bool


def _out(p: Principal) -> PrincipalOut:
    return PrincipalOut(
        username=p.username, display_name=p.display_name, kind=p.kind, is_admin=p.is_admin
    )


@router.get("/me")
def me(principal: CurrentPrincipal) -> PrincipalOut:
    """The signed-in Author."""
    return _out(principal)


@router.get("/principals")
def search_principals(
    session: DbSession,
    _caller: CurrentPrincipal,
    q: Annotated[str, Query(min_length=1, max_length=200)],
) -> list[PrincipalOut]:
    """Humans who have signed in, matched by username or name, for adding as members."""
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
    return [_out(p) for p in rows]
