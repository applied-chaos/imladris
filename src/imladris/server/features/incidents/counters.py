import uuid
from collections.abc import Callable, Collection

from sqlalchemy.orm import Session

Counter = Callable[[Session, Collection[uuid.UUID]], dict[uuid.UUID, int]]

_counters: dict[str, Counter] = {}


def incident_counter(name: str) -> Callable[[Counter], Counter]:
    """Register a per-Incident count shown in the Incident list (e.g. `findings`)."""

    def register(fn: Counter) -> Counter:
        _counters[name] = fn
        return fn

    return register


def count_all(session: Session, ids: Collection[uuid.UUID]) -> dict[uuid.UUID, dict[str, int]]:
    out: dict[uuid.UUID, dict[str, int]] = {i: {} for i in ids}
    for name, fn in _counters.items():
        counts = fn(session, ids)
        for i in ids:
            out[i][name] = counts.get(i, 0)
    return out
