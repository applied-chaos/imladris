"""Tag management commands against the API contract."""

from typing import Any

from cli_server import Server

BASE = "/api/incidents/INC-0001/tags"
SYSTEM = "/api/settings/tags"


def managed(**over: Any) -> dict[str, Any]:
    return {
        "name": "lateral", "color": "teal", "scope": "incident", "exportable": True,
        "version": 3, "uses": 4, **over,
    }  # fmt: skip


def test_list_without_code_reads_system_tags() -> None:
    server = Server((200, [managed(scope="system", exportable=False)]))
    out = server.ok("tags", "list")
    assert server.requests[0].url.path == SYSTEM
    assert all(w in out for w in ("lateral", "teal", "system", "EXPORTABLE", "USES"))


def test_create_incident_and_system() -> None:
    server = Server((201, managed()), (201, managed(scope="system")))
    server.ok("tags", "create", "lateral", "--incident", "INC-0001", "--colour", "teal")
    assert server.requests[0].url.path == BASE
    assert server.sent(0) == {"name": "lateral", "color": "teal"}
    server.ok("tags", "create", "lateral", "--system", "--exportable")
    assert server.requests[1].url.path == SYSTEM
    assert server.sent(1) == {"name": "lateral", "exportable": True}


def test_scope_option_is_required_exactly_once() -> None:
    server = Server()
    assert server.run("tags", "create", "x")[0] != 0
    assert server.run("tags", "create", "x", "--system", "--incident", "INC-0001")[0] != 0
    assert server.requests == []


def test_rename_recolour_exportable() -> None:
    server = Server((200, managed()), (200, managed()), (200, managed()), (200, managed()))
    server.ok("tags", "rename", "lateral", "moved", "--incident", "INC-0001", "--version", "3")
    assert server.requests[0].method == "PATCH"
    assert server.requests[0].url.path == f"{BASE}/lateral"
    assert server.sent(0) == {"version": 3, "name": "moved"}
    server.ok("tags", "recolour", "lateral", "none", "--system", "--version", "3")
    assert server.requests[1].url.path == f"{SYSTEM}/lateral"
    assert server.sent(1) == {"version": 3, "color": None}
    server.ok("tags", "recolour", "lateral", "red", "--system", "--version", "3")
    assert server.sent(2) == {"version": 3, "color": "red"}
    server.ok("tags", "exportable", "lateral", "off", "--system", "--version", "3")
    assert server.sent(3) == {"version": 3, "exportable": False}


def test_rename_requires_version() -> None:
    assert Server().run("tags", "rename", "a", "b", "--system")[0] != 0


def test_stale_conflict_shows_current() -> None:
    server = Server((409, {"message": "Stale", "current": managed(version=9)}))
    code, out = server.run("tags", "rename", "lateral", "m", "--system", "--version", "3")
    assert code != 0
    assert "Current record" in out


def test_delete_confirms_with_uses_then_deletes() -> None:
    server = Server((200, managed()), (200, {"uses_removed": 4}))
    out = server.ok(
        "tags", "delete", "lateral", "--incident", "INC-0001", "--version", "3", "--yes"
    )
    assert "4" in out
    assert server.requests[0].method == "GET"
    assert server.requests[1].method == "DELETE"
    assert server.requests[1].url.path == f"{BASE}/lateral"
    assert server.params(1) == {"version": "3"}


def test_delete_without_yes_aborts_non_interactively() -> None:
    server = Server((200, managed()))
    code, out = server.run("tags", "delete", "lateral", "--incident", "INC-0001", "--version", "3")
    assert code == 1
    assert "--yes" in out
    assert [r.method for r in server.requests] == ["GET"]
