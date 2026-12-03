import uuid

from imladris.server.features.citations.models import Stance
from imladris.server.features.findings.schemas import NodeKey, Problem, SupportState
from imladris.server.features.findings.support import Graph, Link, evaluate
from imladris.server.features.review.models import ReviewState


def ids(n: int) -> list[uuid.UUID]:
    return [uuid.uuid4() for _ in range(n)]


def graph(states: dict[NodeKey, ReviewState]) -> tuple[Graph, uuid.UUID, uuid.UUID, uuid.UUID]:
    """FD-001 cites RL-001 and EV-001; RL-001 cites EV-001."""
    fd, rl, ev = ids(3)
    return (
        Graph(
            codes={
                ("finding", fd): "FD-001",
                ("relationship", rl): "RL-001",
                ("evidence", ev): "EV-001",
            },
            labels={},
            links={
                fd: [
                    Link("relationship", rl, Stance.SUPPORTS),
                    Link("evidence", ev, Stance.SUPPORTS),
                ],
                rl: [Link("evidence", ev, Stance.SUPPORTS)],
            },
            states=states,
        ),
        fd,
        rl,
        ev,
    )


def test_all_accepted_is_supported() -> None:
    g, fd, _, _ = graph({})
    assert evaluate(g, fd).supported is True


def test_rejected_link_breaks_support() -> None:
    g, fd, rl, _ = graph({})
    g.states[("relationship", rl)] = ReviewState.REJECTED
    out = evaluate(g, fd)
    assert out.supported is False
    assert [p.kind for p in out.problems] == [Problem.REJECTED]
    assert out.problems[0].path == ["FD-001", "RL-001"]


def test_proposed_link_is_not_counted_and_does_not_break_support() -> None:
    g, fd, rl, _ = graph({})
    g.states[("relationship", rl)] = ReviewState.PROPOSED
    out = evaluate(g, fd)
    assert out.supported is True
    assert out.counted_links == 1
    assert out.problems == []


def test_only_proposed_links_leave_it_unsupported_and_say_why() -> None:
    g, fd, rl, _ = graph({})
    g.links[fd] = [Link("relationship", rl, Stance.SUPPORTS)]
    g.states[("relationship", rl)] = ReviewState.PROPOSED
    out = evaluate(g, fd)
    assert out.supported is False
    assert {p.kind for p in out.problems} == {Problem.NO_EVIDENCE, Problem.PROPOSED}


def refuted_graph(refuter: ReviewState) -> tuple[Graph, uuid.UUID]:
    """FD-001 is supported by EV-001 and refuted by RL-002, which has the given Review State."""
    fd, rl, ev = ids(3)
    g = Graph(
        codes={
            ("finding", fd): "FD-001",
            ("relationship", rl): "RL-002",
            ("evidence", ev): "EV-001",
        },
        labels={},
        links={
            fd: [
                Link("evidence", ev, Stance.SUPPORTS),
                Link("relationship", rl, Stance.REFUTES),
            ]
        },
        states={("relationship", rl): refuter},
    )
    return g, fd


def test_accepted_refuter_outweighing_the_support_refutes() -> None:
    g, fd = refuted_graph(ReviewState.ACCEPTED)
    out = evaluate(g, fd)
    assert out.state is SupportState.REFUTED
    assert [r.code for r in out.refuted_by] == ["RL-002"]


def test_rejected_refuter_does_not_refute() -> None:
    g, fd = refuted_graph(ReviewState.REJECTED)
    out = evaluate(g, fd)
    assert out.state is SupportState.SUPPORTED
    assert out.refuted_by == []


def test_proposed_refuter_is_not_counted() -> None:
    g, fd = refuted_graph(ReviewState.PROPOSED)
    out = evaluate(g, fd)
    assert out.state is SupportState.SUPPORTED
    assert out.refuted_by == []
