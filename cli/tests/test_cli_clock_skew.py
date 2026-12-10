"""The CLI clock-skew commands against the Laravel API contract."""

from typing import Any, ClassVar

from cli_server import Server

CORRECTION: dict[str, Any] = {
    "id": "c1",
    "version": 1,
    "incident_reference": "INC-1",
    "source": "EVD-42",
    "source_name": "/var/log/auth.log",
    "offset_seconds": -240,
    "valid_from": "2026-10-01T00:00:00+00:00",
    "valid_until": "2026-11-01T00:00:00+00:00",
    "rationale": "ran 4 minutes fast",
    "recorded_by": "priya",
    "recorded_at": "2026-12-10T09:00:00+00:00",
}


class SkewServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("clock-skew",)


def test_list_follows_the_cursor() -> None:
    server = SkewServer(
        (200, {"data": [CORRECTION], "next_cursor": "abc"}),
        (200, {"data": [{**CORRECTION, "id": "c2"}], "next_cursor": None}),
    )
    out = server.ok("list", "INC-1")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/clock-skew-corrections"
    assert server.params(1) == {"cursor": "abc"}
    assert "c1" in out
    assert "c2" in out
    assert "-240 s" in out


def test_add_posts_the_correction() -> None:
    server = SkewServer((201, CORRECTION))
    out = server.ok(
        "add",
        "INC-1",
        "EVD-42",
        "--offset-seconds",
        "-240",
        "--from",
        "2026-10-01T00:00:00Z",
        "--until",
        "2026-11-01T00:00:00Z",
        "--why",
        "ran 4 minutes fast",
    )
    assert server.sent() == {
        "source": "EVD-42",
        "offset_seconds": -240,
        "valid_from": "2026-10-01T00:00:00Z",
        "valid_until": "2026-11-01T00:00:00Z",
        "rationale": "ran 4 minutes fast",
    }
    assert "Recorded c1  EVD-42 (/var/log/auth.log)  -240 s" in out
    assert "Why: ran 4 minutes fast" in out


def test_revise_sends_only_what_changes_with_the_version() -> None:
    server = SkewServer((200, {**CORRECTION, "version": 2, "offset_seconds": -300}))
    out = server.ok("revise", "INC-1", "c1", "--version", "1", "--offset-seconds", "-300")
    assert server.requests[0].method == "PATCH"
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/clock-skew-corrections/c1"
    assert server.sent() == {"version": 1, "offset_seconds": -300}
    assert "Revised c1" in out


def test_revoke_sends_the_version() -> None:
    server = SkewServer((204, b""))
    assert "Revoked c1" in server.ok("revoke", "INC-1", "c1", "--version", "2")
    assert server.requests[0].method == "DELETE"
    assert server.params(0)["version"] == "2"


def test_a_stale_revision_is_reported() -> None:
    server = SkewServer(
        (
            409,
            {
                "message": "stale",
                "code": "version.stale",
                "current": {**CORRECTION, "version": 3},
            },
        )
    )
    code, _ = server.run("revoke", "INC-1", "c1", "--version", "1")
    assert code == 1
