"""The CLI's categories command and --category options against the Laravel API contract (#111)."""

from typing import Any

from cli_server import Server

BASE = "/api/incidents/INC-0001"
CATEGORIES: list[dict[str, Any]] = [
    {"id": "a", "subject": "event", "kind": None, "name": "initial-access", "retired": False,
     "version": 1},
    {"id": "b", "subject": "observation", "kind": "host", "name": "crown-jewel", "retired": True,
     "version": 2},
]  # fmt: skip
EVENT: dict[str, Any] = {
    "code": "EVT-001",
    "kind": "other",
    "title": "Logon",
    "description": "Logon",
    "time": "2026-11-28T02:29:00Z",
    "end_time": None,
    "recorded_time": "2026-11-28T02:29:00Z",
    "precision": "second",
    "original_timestamp": "",
    "source_zone": "UTC",
    "skew": None,
    "observations": [],
    "threat_actors": [],
    "author": "ann",
    "recorded_at": "2026-12-04T10:00:00Z",
    "uncited": True,
    "review_state": "accepted",
    "version": 1,
    "category": "initial-access",
    "category_retired": True,
}
OBS: dict[str, Any] = {
    "code": "HO-001",
    "kind": "host",
    "name": "fs-01",
    "attributes": {"name": "fs-01"},
    "created_by": "ann",
    "created_at": "2026-12-04T10:00:00+00:00",
    "review_state": "accepted",
    "outgoing": [],
    "incoming": [],
    "version": 2,
    "category": "crown-jewel",
    "category_retired": False,
}


def test_list_sends_filters_and_prints_a_table() -> None:
    server = Server((200, CATEGORIES))
    out = server.ok(
        "categories", "list", "--subject", "observation", "--kind", "host", "--include-retired"
    )
    assert server.requests[0].url.path == "/api/categories"
    assert server.params() == {"subject": "observation", "kind": "host", "include_retired": "true"}
    assert all(w in out for w in ("initial-access", "crown-jewel", "retired", "active"))


def test_list_without_options_sends_no_params() -> None:
    server = Server((200, []))
    assert "No categories" in server.ok("categories", "list")
    assert server.params() == {}


def test_event_add_and_edit_send_the_category_name() -> None:
    server = Server((201, EVENT))
    server.ok(
        "events", "add", "INC-0001", "2026-11-28T02:29:00Z",
        "--title", "Logon", "--category", "initial-access",
    )  # fmt: skip
    assert server.sent()["category"] == "initial-access"

    server = Server((200, EVENT))
    server.ok("events", "edit", "INC-0001", "EVT-001", "--version", "1", "--category", "x")
    assert server.sent() == {"category": "x", "version": 1}


def test_edit_clears_with_no_category_and_leaves_it_alone_otherwise() -> None:
    server = Server((200, EVENT), (200, OBS), (200, OBS))
    server.ok("events", "edit", "INC-0001", "EVT-001", "--version", "1", "--no-category")
    assert server.sent(0) == {"category": None, "version": 1}
    server.ok("observations", "edit", "INC-0001", "HO-001", "--version", "2", "--no-category")
    assert server.sent(1) == {"category": None, "version": 2}
    server.ok("events", "edit", "INC-0001", "EVT-001", "--version", "1", "--description", "d")
    assert "category" not in server.sent(2)


def test_category_and_no_category_together_are_refused() -> None:
    server = Server()
    code, _ = server.run(
        "events",
        "edit",
        "INC-0001",
        "EVT-001",
        "--version",
        "1",
        "--category",
        "a",
        "--no-category",
    )
    assert code != 0
    assert server.requests == []


def test_observation_add_and_edit_send_the_category() -> None:
    server = Server((201, OBS))
    server.ok("observations", "add", "INC-0001", "host", "fs-01", "--category", "crown-jewel")
    assert server.requests[0].url.path == f"{BASE}/observations"
    assert server.sent()["category"] == "crown-jewel"

    server = Server((200, OBS))
    server.ok("observations", "edit", "INC-0001", "HO-001", "--version", "2", "--category", "c")
    assert server.sent() == {"category": "c", "version": 2}


def test_show_prints_the_category_and_flags_a_retired_one() -> None:
    assert "Category     initial-access (retired)" in Server((200, EVENT)).ok(
        "events", "show", "INC-0001", "EVT-001"
    )
    out = Server((200, OBS)).ok("observations", "show", "INC-0001", "HO-001")
    assert "crown-jewel" in out
    assert "retired" not in out


def test_bulk_set_and_clear() -> None:
    result = {"matched": 2, "changed": 2, "skipped": 0}
    server = Server((200, result), (200, result))
    out = server.ok(
        "categories",
        "set",
        "detection",
        "--incident",
        "INC-0001",
        "--code",
        "EVT-001",
        "--code",
        "EVT-002",
    )
    assert server.requests[0].url.path == f"{BASE}/bulk/category"
    assert server.sent() == {
        "type": "events",
        "codes": ["EVT-001", "EVT-002"],
        "category": "detection",
    }
    assert "2 matched, 2 changed, 0 skipped" in out
    server.ok("categories", "set", "--clear", "--incident", "INC-0001", "--filter", "kind:host")
    assert server.sent(1) == {"type": "observations", "filter": "kind:host", "category": None}


def test_bulk_set_needs_category_xor_clear() -> None:
    server = Server()
    assert server.run("categories", "set", "--incident", "INC-0001", "--code", "EVT-001")[0] != 0
