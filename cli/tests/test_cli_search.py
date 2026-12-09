"""The CLI search command against the Laravel API contract."""

from typing import Any, ClassVar

from cli_server import Server


def hit(reference: str, kind: str = "observation", **extra: Any) -> dict[str, Any]:
    return {
        "kind": kind,
        "id": reference,
        "reference": reference,
        "incident_reference": "INC-1",
        "title": "Login from the jump box",
        "content_withheld": False,
        "matched": "text",
        "type": "authentication",
        "type_label": "Authentication",
        "time": None,
        "confidence": None,
        "disposition": None,
        "review_status": None,
        "status": None,
        "retracted": False,
        **extra,
    }


def page(
    data: list[dict[str, Any]], next_cursor: str | None = None, truncated: bool = False
) -> dict[str, Any]:
    return {"data": data, "truncated": truncated, "next_cursor": next_cursor}


class SearchServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("search",)


def test_query_is_passed_through_and_hits_are_listed() -> None:
    server = SearchServer(
        (200, page([hit("OBS-1"), hit("ENT-2", "entity", incident_reference=None)]))
    )
    out = server.ok("kerberoast OR ticket")
    assert server.requests[0].url.path == "/api/v1/search"
    assert server.params() == {"q": "kerberoast OR ticket", "limit": "50"}
    assert "OBS-1" in out
    assert "Login from the jump box" in out
    assert "ENT-2" in out


def test_identifier_lookup_and_filters_are_sent_as_the_api_names_them() -> None:
    server = SearchServer((200, page([hit("ENT-1", "entity", matched="identifier")])))
    server.ok(
        "--identifier", "10.9.9.9", "--namespace", "ip", "--at", "2026-11-01T00:00:00Z",
        "--incident", "INC-1", "--entity", "ENT-3", "--kind", "assertion", "--type", "persistence",
        "--from", "2026-10-01", "--to", "2026-10-02", "--confidence", "high",
        "--disposition", "accepted", "--review-status", "stale", "--limit", "10",
    )  # fmt: skip
    assert server.params() == {
        "identifier": "10.9.9.9",
        "namespace": "ip",
        "at": "2026-11-01T00:00:00Z",
        "incident": "INC-1",
        "entity": "ENT-3",
        "kind": "assertion",
        "type": "persistence",
        "from": "2026-10-01",
        "to": "2026-10-02",
        "confidence": "high",
        "disposition": "accepted",
        "review_status": "stale",
        "limit": "10",
    }


def test_all_follows_the_cursor_and_without_it_says_more_exist() -> None:
    server = SearchServer((200, page([hit("OBS-1")], "abc")), (200, page([hit("OBS-2")])))
    out = server.ok("login", "--all")
    assert "cursor" not in server.params(0)
    assert server.params(1)["cursor"] == "abc"
    assert "OBS-1" in out
    assert "OBS-2" in out
    assert "More results" not in out

    out = SearchServer((200, page([hit("OBS-1")], "abc"))).ok("login")
    assert "More results exist" in out


def test_withheld_content_and_truncation_are_marked() -> None:
    withheld = hit("OBS-4", content_withheld=True, title=None)
    out = SearchServer((200, page([withheld], truncated=True))).ok("OBS-4")
    assert "(content withheld)" in out
    assert "narrow the search" in out


def test_nothing_found_does_not_imply_hidden_records() -> None:
    out = SearchServer((200, page([]))).ok("zebra")
    assert "Nothing found among the records you can read." in out


def test_empty_search_error_is_printed() -> None:
    body = {
        "message": "Say what to search for: q, an identifier, or a filter.",
        "code": "search.empty",
    }
    code, out = SearchServer((422, body)).run("--kind", "action")
    assert code == 1
    assert "Say what to search for" in out
