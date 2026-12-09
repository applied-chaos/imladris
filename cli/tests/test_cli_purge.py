"""The CLI purge commands against the Laravel API contract."""

from typing import Any, ClassVar

from cli_server import Server

PURGE: dict[str, Any] = {
    "id": "0a1b",
    "subject": "evidence_item",
    "reference": "PRG-1",
    "subject_reference": "EVD-90",
    "incident_reference": "INC-3",
    "reason": "personal data",
    "requested_by": "priya",
    "requested_at": "2026-12-11T10:00:00+00:00",
    "complete": True,
    "completed_at": "2026-12-11T10:01:00+00:00",
    "last_error": None,
    "purged_records": 4,
}
RUNNING: dict[str, Any] = {
    **PURGE,
    "complete": False,
    "completed_at": None,
    "last_error": "S3 went away",
}


class PurgeServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("purge",)


def test_start_sends_subject_reason_and_confirmation() -> None:
    server = PurgeServer((200, PURGE))
    out = server.ok("start", "EVD-90", "--reason", "personal data", "--confirm", "EVD-90")
    assert server.requests[0].url.path == "/api/v1/purges"
    assert server.sent() == {"subject": "EVD-90", "reason": "personal data", "confirm": "EVD-90"}
    assert "PRG-1 EVD-90 (INC-3)" in out
    assert "4 record(s) purged" in out


def test_start_says_how_to_resume_a_purge_that_has_not_finished() -> None:
    out = PurgeServer((202, RUNNING)).ok("start", "EVD-90", "--reason", "x", "--confirm", "EVD-90")
    assert "last error: S3 went away" in out
    assert "run this command again" in out


def test_start_needs_the_confirmation() -> None:
    code, _ = PurgeServer().run("start", "EVD-90", "--reason", "x")
    assert code != 0


def test_list_follows_the_cursor_and_prints_a_table() -> None:
    server = PurgeServer(
        (200, {"data": [PURGE], "next_cursor": "abc"}),
        (200, {"data": [RUNNING], "next_cursor": None}),
    )
    out = server.ok("list")
    assert server.params(1) == {"cursor": "abc"}
    assert out.count("EVD-90") == 2
    assert " yes " in out
    assert " no " in out


def test_show_reads_one_purge() -> None:
    server = PurgeServer((200, PURGE))
    out = server.ok("show", "0a1b")
    assert server.requests[0].url.path == "/api/v1/purges/0a1b"
    assert "reason: personal data" in out
