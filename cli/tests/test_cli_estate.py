"""The CLI estate commands against the Laravel API contract."""

from typing import Any, ClassVar

from cli_server import Server


def state(
    dimension: str,
    value: str = "unknown",
    pending: list[dict[str, Any]] | None = None,
    conflicts: list[dict[str, Any]] | None = None,
) -> Any:
    return {
        "dimension": dimension,
        "value": value,
        "current": None,
        "pending": pending or [],
        "conflicts": conflicts or [],
    }


PROPOSAL = {
    "reference": "AST-9",
    "incident": "INC-1",
    "value": "confirmed",
    "review_status": "stale",
}
ROW: dict[str, Any] = {
    "entity": {"reference": "ENT-1", "name": "WEB-01", "kind": "server"},
    "states": [
        state(
            "compromise",
            "investigated_no_evidence",
            conflicts=[{"reference": "AST-3", "incident": "INC-2", "value": "confirmed"}],
        ),
        state("containment"),
        state("remediation"),
        state("coverage", pending=[PROPOSAL]),
    ],
    "vulnerabilities": {
        "instances": 2,
        "exposed": 1,
        "exploitation_suspected": 0,
        "exploitation_confirmed": 1,
        "remediated": 0,
        "verified": 0,
        "pending": 0,
    },
}


class EstateServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("estate",)


def test_list_follows_the_cursor_passes_filters_and_lists_proposals_apart() -> None:
    server = EstateServer(
        (200, {"data": [ROW], "next_cursor": "c1"}),
        (200, {"data": [], "next_cursor": None}),
    )
    out = server.ok("list", "--compromise", "unknown", "--pending", "--vulnerable", "--q", "web")
    assert server.requests[0].url.path == "/api/v1/estate"
    assert server.params(0) == {
        "compromise": "unknown",
        "pending": "1",
        "vulnerable": "1",
        "q": "web",
    }
    assert server.params(1)["cursor"] == "c1"
    assert "investigated_no_evidence" in out
    assert "not_compromised" not in out
    assert "2: 1 exposed, 1 exploitation confirmed" in out
    assert "CONFLICT" in out
    assert (
        "ENT-1 compromise: investigated_no_evidence above, but INC-2 says confirmed (AST-3)" in out
    )
    assert "Proposals waiting for review (not counted above):" in out
    assert "AST-9  ENT-1 coverage confirmed (INC-1, stale, support changed)" in out


def test_propose_sends_an_entity_state_assertion_with_a_stable_key() -> None:
    created = {"reference": "AST-3", "revision": {"id": "rev-1"}}
    server = EstateServer((201, created), (201, created))
    args = ("propose", "INC-1", "ENT-1", "compromise", "confirmed", "--supports", "OBS-4")
    out = server.ok(*args)
    server.ok(*args)
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/assertions"
    assert server.sent(0) == {
        "type": "entity_state",
        "statement": "ENT-1 compromise is confirmed.",
        "subject": {"kind": "entity", "id": "ENT-1"},
        "details": {"dimension": "compromise", "value": "confirmed"},
        "links": [{"relation": "supports", "observation": "OBS-4"}],
    }
    assert (
        server.requests[0].headers["Idempotency-Key"]
        == server.requests[1].headers["Idempotency-Key"]
    )
    assert "Proposed AST-3: ENT-1 compromise confirmed (revision rev-1); pending review" in out


def test_propose_needs_the_whole_assessment_or_none() -> None:
    code, _ = EstateServer().run(
        "propose", "INC-1", "ENT-1", "coverage", "in_progress", "--confidence", "low"
    )
    assert code == 2
