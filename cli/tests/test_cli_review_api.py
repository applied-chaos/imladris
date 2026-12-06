"""Review commands against the Laravel API contract."""

from typing import Any

from cli_server import Server

BASE = "/api/incidents/INC-0001/review"
CLAIM: dict[str, Any] = {
    "code": "FD-001",
    "kind": "finding",
    "claim": "Spray",
    "author": "agent:triage-bot",
    "author_kind": "agent",
    "review_state": "proposed",
    "support": "supported",
    "counted_links": 1,
    "confidence": 70,
    "confidence_label": "high",
    "proposed_at": "2026-12-04T10:00:00+00:00",
}
OBSERVATION: dict[str, Any] = {
    **CLAIM,
    "code": "HO-001",
    "kind": "observation",
    "claim": "wks-fin-14",
    "support": None,
    "counted_links": 0,
    "confidence": None,
    "confidence_label": None,
}
DETAIL: dict[str, Any] = {
    **CLAIM,
    "author_issuer": "lead",
    "reviewed_by": None,
    "reviewed_at": None,
    "reason": "",
    "citations": [
        {
            "code": "EV-001",
            "kind": "evidence",
            "stance": "supports",
            "label": "VPN log",
            "locator": "",
            "excerpt": "",
        }
    ],
    "support_detail": None,
    "relied_on_by": [{"code": "FD-002", "statement": "Exfiltration"}],
}
COUNTS = {
    "all": 2,
    "finding": 1,
    "relationship": 0,
    "verdict": 0,
    "reference_link": 0,
    "observation": 1,
}


def test_list_shows_support_and_filters_by_kind_and_agent() -> None:
    server = Server((200, {"items": [CLAIM, OBSERVATION], "counts": COUNTS, "agents": []}))
    code, out = server.run(
        "review", "list", "INC-0001", "--kind", "finding", "--agent", "agent:triage-bot"
    )
    assert code == 0, out
    assert server.requests[0].url.path == BASE
    assert dict(server.requests[0].url.params) == {"kind": "finding", "agent": "agent:triage-bot"}
    assert "1 supported" in out
    assert "n/a" in out
    assert "2 proposed" in out


def test_show_lists_citations_and_reliant_findings() -> None:
    server = Server((200, DETAIL))
    code, out = server.run("review", "show", "INC-0001", "FD-001")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/FD-001"
    assert "EV-001  VPN log" in out
    assert "Relied on by: FD-002" in out


def test_accept_one_sends_the_reason_and_several_use_the_bulk_route() -> None:
    server = Server((200, {**DETAIL, "review_state": "accepted"}))
    code, out = server.run("review", "accept", "INC-0001", "FD-001", "--reason", "Checked logs")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/FD-001/accept"
    assert server.sent() == {"reason": "Checked logs"}

    server = Server((200, [CLAIM, OBSERVATION]))
    code, out = server.run("review", "accept", "INC-0001", "FD-001", "HO-001")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/accept"
    assert server.sent() == {"codes": ["FD-001", "HO-001"]}
    assert "Accepted FD-001, HO-001" in out


def test_reject_needs_a_reason_and_reports_the_server_refusal() -> None:
    server = Server((200, {**DETAIL, "review_state": "rejected"}))
    code, out = server.run("review", "reject", "INC-0001", "FD-001", "--reason", "No evidence")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/FD-001/reject"
    assert "rejected" in out

    code, _ = Server().run("review", "reject", "INC-0001", "FD-001")
    assert code != 0

    server = Server((409, {"message": "FD-001 not Supported. Add a Citation or leave them out."}))
    code, out = server.run("review", "accept", "INC-0001", "FD-001")
    assert code != 0
    assert "not Supported" in out


def test_list_filters_by_import() -> None:
    server = Server((200, {"items": [CLAIM], "counts": COUNTS, "agents": []}))
    code, out = server.run("review", "list", "INC-0001", "--import", "IM-001")
    assert code == 0, out
    assert dict(server.requests[0].url.params) == {"import": "IM-001"}


def test_list_sends_the_filter_string_untouched() -> None:
    server = Server((200, {"items": [CLAIM], "counts": COUNTS, "agents": []}))
    flt = 'kind:finding -agent:agent tag:"big one" import:IM-001'
    server.ok("review", "list", "INC-0001", "--filter", flt)
    assert server.params() == {"filter": flt}


def test_list_filter_422_names_the_field_and_fails() -> None:
    body = {"message": "Invalid.", "errors": {"filter": ['Unknown field "colour" in filter.']}}
    code, out = Server((422, body)).run("review", "list", "INC-0001", "--filter", "colour:red")
    assert code != 0
    assert 'Unknown field "colour"' in out
