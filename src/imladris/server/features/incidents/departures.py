from collections.abc import Callable

from sqlalchemy.orm import Session

from imladris.server.auth import Principal
from imladris.server.features.incidents.models import Incident

Departure = Callable[[Session, Incident, Principal], None]

_departures: list[Departure] = []


def on_member_removed(fn: Departure) -> Departure:
    """Register work to do before a member leaves an Incident; raise HTTPException to refuse."""
    _departures.append(fn)
    return fn


def run_departures(session: Session, incident: Incident, principal: Principal) -> None:
    for fn in _departures:
        fn(session, incident, principal)
