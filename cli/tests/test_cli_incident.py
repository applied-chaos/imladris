"""The CLI incident commands against the Laravel API contract."""

from typing import Any, ClassVar

from cli_server import Server

INCIDENT: dict[str, Any] = {
    "id": "0a1b",
    "reference": "INC-1",
    "parent_id": None,
    "parent_reference": None,
    "title": "Phishing wave",
    "summary": "Started Monday",
    "version": 1,
    "purged": False,
    "created_at": "2026-12-09T10:00:00+00:00",
    "roles": ["investigator"],
    "capabilities": ["incident.view", "incident.create"],
}
SUB: dict[str, Any] = {
    **INCIDENT,
    "id": "0c2d",
    "reference": "INC-2",
    "parent_id": "0a1b",
    "parent_reference": "INC-1",
}
GRANT: dict[str, Any] = {
    "id": "9f8e",
    "version": 1,
    "incident_id": "0a1b",
    "incident_reference": "INC-1",
    "principal_id": "77aa",
    "username": "sam",
    "display_name": "Sam",
    "role": "agent",
    "inherited": False,
    "granted_by": "priya",
    "granted_at": "2026-12-09T10:00:00+00:00",
}


class IncidentServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("incident",)


def test_list_follows_the_cursor_to_the_last_page() -> None:
    server = IncidentServer(
        (200, {"data": [INCIDENT], "next_cursor": "abc"}),
        (200, {"data": [SUB], "next_cursor": None}),
    )
    out = server.ok("list")
    assert server.requests[0].url.path == "/api/v1/incidents"
    assert server.params(1) == {"cursor": "abc"}
    assert "INC-1" in out
    assert "INC-2" in out


def test_show_names_roles_and_capabilities() -> None:
    server = IncidentServer((200, INCIDENT))
    out = server.ok("show", "INC-1")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1"
    assert "investigator" in out
    assert "incident.create" in out


def test_show_marks_a_purged_incident() -> None:
    out = IncidentServer((200, {**INCIDENT, "purged": True, "title": "[purged]"})).ok(
        "show", "INC-1"
    )
    assert "INC-1  [purged]  PURGED" in out


def test_create_makes_top_level_or_sub_incidents() -> None:
    server = IncidentServer((201, INCIDENT), (201, SUB))
    server.ok("create", "Phishing wave", "--summary", "Started Monday")
    assert server.requests[0].url.path == "/api/v1/incidents"
    assert server.sent(0) == {"title": "Phishing wave", "summary": "Started Monday"}
    out = server.ok("create", "Mailbox rules", "--parent", "INC-1")
    assert server.requests[1].url.path == "/api/v1/incidents/INC-1/sub-incidents"
    assert server.sent(1) == {"title": "Mailbox rules", "summary": None}
    assert "Created INC-2" in out


def test_grants_lists_inherited_and_direct_roles() -> None:
    inherited = {**GRANT, "id": "1111", "inherited": True, "role": "investigator"}
    server = IncidentServer((200, {"data": [inherited, GRANT], "next_cursor": None}))
    out = server.ok("grants", "INC-2")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-2/grants"
    assert "inherited" in out
    assert "direct" in out


def test_grant_names_the_person_and_role() -> None:
    server = IncidentServer((201, GRANT))
    out = server.ok("grant", "INC-1", "sam", "agent")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/grants"
    assert server.sent() == {"principal": "sam", "role": "agent"}
    assert "id 9f8e" in out


def test_revoke_sends_the_version_and_a_stale_one_prints_the_current_grant() -> None:
    server = IncidentServer(
        (204, b""),
        (409, {"message": "stale", "current": {**GRANT, "version": 2}, "code": "version.stale"}),
    )
    server.ok("revoke", "INC-1", "9f8e", "--version", "1")
    assert (server.requests[0].method, server.requests[0].url.path) == (
        "DELETE",
        "/api/v1/incidents/INC-1/grants/9f8e",
    )
    assert server.params(0) == {"version": "1"}
    code, out = server.run("revoke", "INC-1", "9f8e", "--version", "1")
    assert code == 1
    assert '"version": 2' in out


def test_a_refused_grant_exits_1_with_the_server_message() -> None:
    server = IncidentServer(
        (403, {"message": "Only an Administrator grants or revokes the reviewer Role"})
    )
    code, out = server.run("grant", "INC-1", "sam", "reviewer")
    assert code == 1
    assert "Only an Administrator" in out
