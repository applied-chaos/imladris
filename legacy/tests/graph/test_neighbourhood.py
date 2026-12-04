import uuid

from imladris.server.features.graph.neighbourhood import adjacency, neighbourhood

A, B, C, D, E = (uuid.uuid4() for _ in range(5))
CHAIN = adjacency([(A, B), (B, C), (C, D), (D, E)])


def test_walks_depth_hops_from_the_root_in_both_directions() -> None:
    assert neighbourhood(CHAIN, C, 1).depths == {C: 0, B: 1, D: 1}


def test_counts_what_one_more_hop_would_reveal() -> None:
    assert neighbourhood(CHAIN, A, 2).next_hop_adds == 1
    assert neighbourhood(CHAIN, A, 4).next_hop_adds == 0


def test_expanding_a_node_opens_one_hop_around_it() -> None:
    assert neighbourhood(CHAIN, A, 1, expand=[B]).depths == {A: 0, B: 1, C: 2}


def test_expanding_a_node_outside_the_neighbourhood_does_nothing() -> None:
    assert neighbourhood(CHAIN, A, 1, expand=[D]).depths == {A: 0, B: 1}


def test_a_lone_root_has_no_neighbours() -> None:
    assert neighbourhood({}, A, 3) == neighbourhood({}, A, 1)
    assert neighbourhood({}, A, 3).depths == {A: 0}
