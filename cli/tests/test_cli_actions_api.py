"""The CLI's actions commands against the Laravel API contract."""

from typing import Any

from cli_server import Server

BASE = "/api/incidents/INC-0001"
TARGET = {
    "relation": "remediates",
    "code": "HO-001",
    "kind": "host",
    "name": "fs-01",
    "reference": False,
}
ACTION: dict[str, Any] = {
    "code": "CA-001",
    "name": "Isolate fs-01",
    "description": "Pull the NIC",
    "status": "planned",
    "owner": "ann",
    "due": "2026-12-01",
    "done_at": None,
    "targets": [TARGET],
    "confidence": None,
    "review_state": "accepted",
    "support": None,
    "overdue": True,
    "citation_count": 1,
    "author": "ann",
    "author_kind": "human",
    "recorded_at": "2026-12-04T10:00:00Z",
    "updated_at": "2026-12-04T10:00:00Z",
    "version": 3,
}
DETAIL: dict[str, Any] = {
    "action": ACTION,
    "cited_by": ["FD-001"],
    "citations": [
        {
            "id": "c1c1",
            "evidence": "EV-001",
            "stance": "supports",
            "locator": "line 4",
            "excerpt": "",
            "version": 2,
        }
    ],
}
LIST: dict[str, Any] = {
    "items": [ACTION],
    "counts": {"all": 1, "planned": 1, "in_progress": 0, "done": 0, "abandoned": 0},
}


def test_list_filters_and_shows_overdue() -> None:
    server = Server((200, LIST))
    out = server.ok("actions", "list", "INC-0001", "--status", "planned", "--owner", "ann")
    assert server.requests[0].url.path == f"{BASE}/actions"
    assert server.params() == {"status": "planned", "owner": "ann"}
    assert "2026-12-01 (overdue)" in out
    assert "1 actions: 1 planned" in out


def test_list_sends_the_filter_string_untouched() -> None:
    server = Server((200, LIST))
    flt = 'status:done -owner:none tag:contain "isolate fs"'
    server.ok("actions", "list", "INC-0001", "--filter", flt)
    assert server.params() == {"filter": flt}


def test_show_prints_targets_version_and_citation_ids() -> None:
    out = Server((200, DETAIL)).ok("actions", "show", "INC-0001", "CA-001")
    assert "Remediates   HO-001 fs-01" in out
    assert "Version      3" in out
    assert "Cited by     FD-001" in out
    assert "c1c1" in out


def test_add_sends_targets_and_citations() -> None:
    server = Server((201, DETAIL))
    server.ok(
        "actions",
        "add",
        "INC-0001",
        "Isolate fs-01",
        "--remediates",
        "HO-001",
        "--mitigates",
        "EX-001",
        "--owner",
        "ann",
        "--due",
        "2026-12-01",
        "--cite",
        "EV-001",
    )
    assert server.requests[0].url.path == f"{BASE}/actions"
    sent = server.sent()
    assert sent["targets"] == [
        {"relation": "mitigates", "code": "EX-001"},
        {"relation": "remediates", "code": "HO-001"},
    ]
    assert sent["citations"] == [{"evidence": "EV-001", "locator": "", "excerpt": ""}]
    assert sent["owner"] == "ann"
    assert "status" not in sent


def test_edit_done_uncite_and_delete_need_the_version() -> None:
    server = Server()
    for args in (
        ("edit", "INC-0001", "CA-001", "--name", "x"),
        ("done", "INC-0001", "CA-001"),
        ("uncite", "INC-0001", "CA-001", "c1c1"),
        ("delete", "INC-0001", "CA-001"),
    ):
        code, _ = server.run("actions", *args)
        assert code == 2
    assert server.requests == []


def test_edit_sends_only_given_fields_and_clears_owner() -> None:
    server = Server((200, DETAIL), (200, DETAIL))
    server.ok("actions", "edit", "INC-0001", "CA-001", "--version", "3", "--name", "Better")
    assert server.requests[0].method == "PATCH"
    assert server.sent() == {"name": "Better", "version": 3}
    server.ok("actions", "edit", "INC-0001", "CA-001", "--version", "3", "--owner", "", "--due", "")
    assert server.sent(1) == {"owner": None, "due": None, "version": 3}


def test_done_sets_status_and_optional_time() -> None:
    done = {**DETAIL, "action": {**ACTION, "status": "done", "support": "unsupported"}}
    server = Server((200, done), (200, done))
    out = server.ok("actions", "done", "INC-0001", "CA-001", "--version", "3")
    assert server.sent() == {"status": "done", "version": 3}
    assert "CA-001 is done (unsupported)" in out
    server.ok(
        "actions", "done", "INC-0001", "CA-001", "--version", "3", "--at", "2026-12-02T09:00:00Z"
    )
    assert server.sent(1)["done_at"] == "2026-12-02T09:00:00Z"


def test_cite_uncite_and_delete() -> None:
    server = Server((201, {"evidence": "EV-002", "stance": "supports"}), (204, None), (204, None))
    server.ok("actions", "cite", "INC-0001", "CA-001", "EV-002", "--locator", "line 2")
    assert server.requests[0].url.path == f"{BASE}/actions/CA-001/citations"
    assert server.sent()["locator"] == "line 2"
    server.ok("actions", "uncite", "INC-0001", "CA-001", "c1c1", "--version", "2")
    assert server.requests[1].url.path == f"{BASE}/actions/CA-001/citations/c1c1"
    assert server.requests[1].url.params["version"] == "2"
    server.ok("actions", "delete", "INC-0001", "CA-001", "--version", "3")
    assert server.requests[2].url.params["version"] == "3"
