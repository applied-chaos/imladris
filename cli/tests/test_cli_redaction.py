"""The CLI redaction commands against the Laravel API contract."""

from typing import Any, ClassVar

from cli_server import Server

REVIEW: dict[str, Any] = {
    "id": "r1",
    "version": 1,
    "incident_reference": "INC-1",
    "subject_type": "assertion",
    "subject_id": "a1",
    "subject_reference": "AST-3",
    "purged_reference": "OBS-9",
    "opened_at": "2026-12-10T09:00:00+00:00",
    "cleared_at": None,
    "cleared_by": None,
    "note": None,
}


class RedactionServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("redaction",)


def test_list_asks_for_open_reviews_unless_all() -> None:
    server = RedactionServer((200, {"data": [REVIEW], "next_cursor": None}))
    out = server.ok("list", "INC-1")
    assert server.params(0) == {"open": "1"}
    for expected in ("AST-3", "OBS-9", "open"):
        assert expected in out

    everything = RedactionServer(
        (
            200,
            {
                "data": [{**REVIEW, "cleared_at": "x", "cleared_by": "sam", "note": "fine"}],
                "next_cursor": None,
            },
        )
    )
    out = everything.ok("list", "INC-1", "--all")
    assert everything.params(0) == {}
    assert "cleared by sam: fine" in out


def test_clear_posts_the_note() -> None:
    cleared = {**REVIEW, "cleared_at": "x", "cleared_by": "sam", "note": "nothing to redact"}
    server = RedactionServer((200, cleared))
    out = server.ok("clear", "INC-1", "r1", "--note", "nothing to redact")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/redaction-reviews/r1/clear"
    assert server.sent() == {"note": "nothing to redact"}
    assert "Cleared AST-3 (OBS-9): nothing to redact" in out
