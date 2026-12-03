"""How features take part in an Observation Merge: each `<feature>/merge.py` exports `MERGE`."""

import functools
import uuid
from collections.abc import Callable, Sequence
from dataclasses import dataclass
from typing import Protocol

from pydantic import TypeAdapter
from sqlalchemy.orm import Session

from imladris.server import features
from imladris.server.auth import Principal
from imladris.server.features.citations.schemas import CitationIn
from imladris.server.features.incidents.models import Incident
from imladris.server.features.observations.models import Kind, Observation

type ProposedClaims = list[tuple[str, Principal]]
type Collisions = list[tuple[str, str]]


@dataclass(frozen=True)
class MergePair:
    """The two Observations of one Merge, with what a participant needs to act on them."""

    session: Session
    incident: Incident
    absorbed: Observation
    survivor: Observation
    citations: Sequence[CitationIn] = ()


class MergeParticipant(Protocol):
    """What the engine needs from a record type that follows a Merge, whatever its snapshot."""

    @property
    def name(self) -> str: ...
    @property
    def label(self) -> str: ...
    @property
    def kinds(self) -> frozenset[Kind] | None: ...
    @property
    def order(self) -> int: ...
    def count(self, pair: MergePair) -> int: ...
    def collisions(self, pair: MergePair) -> Collisions: ...
    def proposed(self, pair: MergePair) -> ProposedClaims: ...
    def move(self, pair: MergePair) -> object: ...
    def restore(self, pair: MergePair, stored: object) -> None: ...


def _no_claims(pair: MergePair) -> ProposedClaims:
    return []


def _no_collisions(pair: MergePair) -> Collisions:
    return []


@dataclass(frozen=True)
class Participant[S]:
    """A record type that moves from the absorbed Observation to the survivor.

    `mover` returns a snapshot of type S, stored as JSON; `restorer` gets it back to undo the move.
    """

    name: str
    label: str
    kinds: frozenset[Kind] | None
    order: int
    snapshot: TypeAdapter[S]
    counter: Callable[[MergePair], int]
    mover: Callable[[MergePair], S]
    restorer: Callable[[MergePair, S], None]
    proposer: Callable[[MergePair], ProposedClaims] = _no_claims
    collider: Callable[[MergePair], Collisions] = _no_collisions

    def count(self, pair: MergePair) -> int:
        return self.counter(pair)

    def collisions(self, pair: MergePair) -> Collisions:
        return self.collider(pair)

    def proposed(self, pair: MergePair) -> ProposedClaims:
        return self.proposer(pair)

    def move(self, pair: MergePair) -> object:
        return self.snapshot.dump_python(self.mover(pair), mode="json")

    def restore(self, pair: MergePair, stored: object) -> None:
        self.restorer(pair, self.snapshot.validate_python(stored))


@dataclass(frozen=True)
class MergeContribution:
    participants: tuple[MergeParticipant, ...]


def ids_snapshot() -> TypeAdapter[list[uuid.UUID]]:
    return TypeAdapter(list[uuid.UUID])


@functools.cache
def participants() -> tuple[MergeParticipant, ...]:
    found: list[MergeParticipant] = []
    for module in features.feature_modules("merge"):
        contribution = getattr(module, "MERGE", None)
        if isinstance(contribution, MergeContribution):
            found.extend(contribution.participants)
    names = [p.name for p in found]
    if len(set(names)) != len(names):
        raise RuntimeError(f"Duplicate Merge participants in {sorted(names)}")
    return tuple(sorted(found, key=lambda p: p.order))


def applicable(kind: Kind) -> list[MergeParticipant]:
    return [p for p in participants() if p.kinds is None or kind in p.kinds]
