"""The CLI's tag commands and --tag options against the Laravel API contract."""

from typing import Any

from cli_server import Server

BASE = "/api/incidents/INC-0001"
TAGS: list[dict[str, Any]] = [{"name": "lateral", "color": "teal", "scope": "incident"}]
EVENT: dict[str, Any] = {
    "code": "EVT-001",
    "kind": "other",
    "title": "Logon",
    "description": "",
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
    "tags": TAGS,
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
    "tags": TAGS,
}


def test_apply_picks_events_by_prefix_and_sends_colour() -> None:
    server = Server((200, TAGS))
    out = server.ok("tags", "apply", "INC-0001", "EVT-001", "lateral", "--colour", "teal")
    assert server.requests[0].method == "POST"
    assert server.requests[0].url.path == f"{BASE}/events/EVT-001/tags"
    assert server.sent() == {"name": "lateral", "color": "teal"}
    assert "lateral" in out


def test_apply_to_an_observation_omits_colour_when_not_given() -> None:
    server = Server((200, TAGS))
    server.ok("tags", "apply", "INC-0001", "HO-001", "lateral")
    assert server.requests[0].url.path == f"{BASE}/observations/HO-001/tags"
    assert server.sent() == {"name": "lateral"}


def test_remove_and_list() -> None:
    server = Server((200, []), (200, TAGS))
    server.ok("tags", "remove", "INC-0001", "EVT-001", "lateral")
    assert server.requests[0].method == "DELETE"
    assert server.requests[0].url.path == f"{BASE}/events/EVT-001/tags/lateral"
    out = server.ok("tags", "list", "INC-0001")
    assert server.requests[1].url.path == f"{BASE}/tags"
    assert all(w in out for w in ("lateral", "teal", "incident"))


def test_event_add_and_edit_apply_each_tag_after_saving() -> None:
    server = Server((201, EVENT), (200, TAGS), (200, TAGS))
    server.ok(
        "events", "add", "INC-0001", "2026-11-28T02:29:00Z", "--title", "Logon",
        "--tag", "a", "--tag", "b", "--tag-colour", "red",
    )  # fmt: skip
    assert [r.method for r in server.requests] == ["POST"] * 3
    assert server.requests[1].url.path == f"{BASE}/events/EVT-001/tags"
    assert server.sent(1) == {"name": "a", "color": "red"}
    assert server.sent(2)["name"] == "b"
    assert "tags" not in server.sent(0)

    server = Server((200, EVENT), (200, TAGS))
    server.ok("events", "edit", "INC-0001", "EVT-001", "--version", "1", "--tag", "a")
    assert [r.method for r in server.requests] == ["PATCH", "POST"]
    assert "tags" not in server.sent(0)


def test_observation_add_and_edit_apply_tags() -> None:
    server = Server((201, OBS), (200, TAGS))
    server.ok("observations", "add", "INC-0001", "host", "fs-01", "--tag", "a")
    assert server.requests[1].url.path == f"{BASE}/observations/HO-001/tags"

    server = Server((200, OBS), (200, TAGS))
    server.ok(
        "observations", "edit", "INC-0001", "HO-001", "--version", "2", "--name", "x", "--tag", "a"
    )
    assert [r.method for r in server.requests] == ["PATCH", "POST"]


def test_show_prints_tags() -> None:
    assert "Tags         lateral" in Server((200, EVENT)).ok(
        "events", "show", "INC-0001", "EVT-001"
    )
    assert "Tags" in Server((200, OBS)).ok("observations", "show", "INC-0001", "HO-001")
