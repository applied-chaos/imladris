from collections.abc import Callable

from sqlalchemy.orm import Session

from imladris.server.features.incidents.access import IncidentAccess

RestrictedNames = Callable[[Session, IncidentAccess], dict[str, list[str]]]

_source: RestrictedNames | None = None


def restricted_names_source(fn: RestrictedNames) -> RestrictedNames:
    """Register who is named on Restricted Evidence (username to Evidence codes) for the Members page.

    The source applies the visibility rule; the incidents feature cannot import evidence.
    """
    global _source
    _source = fn
    return fn


def restricted_names(session: Session, access: IncidentAccess) -> dict[str, list[str]]:
    return _source(session, access) if _source else {}
