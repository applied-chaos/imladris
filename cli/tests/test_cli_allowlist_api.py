"""The CLI allowlist commands against the Laravel API contract."""

from typing import Any

from cli_server import Server

ENTRY: dict[str, Any] = {
    "id": "0a1b",
    "kind": "email",
    "provider": None,
    "value": "ada@example.org",
    "is_admin": False,
    "source": "settings",
    "version": 1,
    "added_by": "root",
    "added_at": "2026-12-04T10:00:00Z",
}
ENV_ENTRY: dict[str, Any] = {
    **ENTRY,
    "id": None,
    "kind": "username",
    "provider": "github",
    "value": "grace",
    "is_admin": True,
    "source": "environment",
    "version": None,
}
URL = "/api/v1/settings/allowlist"


def test_list_shows_qualified_values_and_sources() -> None:
    listing = {"entries": [ENTRY, ENV_ENTRY], "primary": "oidc", "providers": ["oidc", "github"]}
    server = Server((200, listing))
    out = server.ok("allowlist", "list")
    assert (server.requests[0].method, server.requests[0].url.path) == ("GET", URL)
    assert "ada@example.org" in out
    assert "github:grace" in out
    assert "environment" in out
    assert "Primary provider: oidc" in out


def test_add_sends_email_qualified_and_plain_values() -> None:
    server = Server(
        (201, ENTRY),
        (201, {**ENTRY, "kind": "username", "provider": "github", "value": "grace"}),
        (201, {**ENTRY, "kind": "username", "value": "linus", "is_admin": True}),
    )
    server.ok("allowlist", "add", "Ada@Example.org")
    assert server.sent(0) == {"kind": "email", "value": "ada@example.org", "is_admin": False}
    out = server.ok("allowlist", "add", "github:grace")
    assert server.sent(1) == {
        "kind": "username",
        "provider": "github",
        "value": "grace",
        "is_admin": False,
    }
    assert "github:grace" in out
    server.ok("allowlist", "add", "linus", "--admin")
    assert server.sent(2) == {"kind": "username", "value": "linus", "is_admin": True}
    assert all(r.method == "POST" and r.url.path == URL for r in server.requests)


def test_admin_toggle_sends_version_and_flag() -> None:
    server = Server(
        (200, {**ENTRY, "is_admin": True, "version": 2}), (200, {**ENTRY, "version": 3})
    )
    out = server.ok("allowlist", "admin", "0a1b", "--version", "1", "--on")
    assert (server.requests[0].method, server.requests[0].url.path) == ("PATCH", f"{URL}/0a1b")
    assert server.sent(0) == {"version": 1, "is_admin": True}
    assert "Admin" in out
    server.ok("allowlist", "admin", "0a1b", "--version", "2", "--off")
    assert server.sent(1) == {"version": 2, "is_admin": False}


def test_admin_needs_on_or_off() -> None:
    code, _ = Server().run("allowlist", "admin", "0a1b", "--version", "1")
    assert code != 0


def test_remove_sends_the_version() -> None:
    server = Server((204, None))
    out = server.ok("allowlist", "remove", "0a1b", "--version", "1")
    assert (server.requests[0].method, server.requests[0].url.path) == ("DELETE", f"{URL}/0a1b")
    assert server.params() == {"version": "1"}
    assert "Removed 0a1b" in out


def test_stale_version_is_shown_with_the_current_entry() -> None:
    stale = {"message": "This entry changed since you read it.", "current": ENTRY}
    code, out = Server((409, stale)).run("allowlist", "remove", "0a1b", "--version", "1")
    assert code == 1
    assert "changed since you read it" in out
    assert "ada@example.org" in out


def test_validation_errors_are_shown() -> None:
    body = {"message": "Invalid.", "errors": {"value": ["That entry already exists."]}}
    code, out = Server((422, body)).run("allowlist", "add", "ada@example.org")
    assert code == 1
    assert "That entry already exists." in out
