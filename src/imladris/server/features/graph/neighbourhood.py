import uuid
from collections import defaultdict
from collections.abc import Collection, Iterable
from dataclasses import dataclass

Adjacency = dict[uuid.UUID, set[uuid.UUID]]


@dataclass(frozen=True)
class Neighbourhood:
    depths: dict[uuid.UUID, int]
    next_hop_adds: int


def adjacency(edges: Iterable[tuple[uuid.UUID, uuid.UUID]]) -> Adjacency:
    out: Adjacency = defaultdict(set)
    for source, target in edges:
        out[source].add(target)
        out[target].add(source)
    return out


def neighbourhood(
    adjacent: Adjacency, root: uuid.UUID, depth: int, expand: Collection[uuid.UUID] = ()
) -> Neighbourhood:
    """Nodes within `depth` hops of `root`, plus any `expand`ed nodes' neighbours one hop further.

    `next_hop_adds` counts the nodes one more hop would reveal, before expansion.
    """
    depths = {root: 0}
    frontier = {root}
    for hop in range(1, depth + 1):
        frontier = {n for f in frontier for n in adjacent.get(f, ())} - depths.keys()
        depths.update(dict.fromkeys(frontier, hop))
    next_hop_adds = len({n for f in frontier for n in adjacent.get(f, ())} - depths.keys())
    for node in expand:
        if node in depths:
            opened = adjacent.get(node, set()) - depths.keys()
            depths.update(dict.fromkeys(opened, depths[node] + 1))
    return Neighbourhood(depths, next_hop_adds)
