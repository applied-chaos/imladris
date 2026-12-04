from typing import Annotated

from fastapi import Depends, HTTPException, status

from imladris.server.auth import CurrentPrincipal, Principal


def require_admin(principal: CurrentPrincipal) -> Principal:
    """Admins manage retention. Admin confers no access to any Incident's contents."""
    if not principal.is_admin:
        raise HTTPException(status.HTTP_403_FORBIDDEN, "Requires the Admin role")
    return principal


AsAdmin = Annotated[Principal, Depends(require_admin)]
