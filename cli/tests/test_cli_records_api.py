"""The CLI's records list against the Laravel API's contract (#116)."""

import json
from typing import Any

from cli_server import Server

ROW: dict[str, Any] = {
    "type": "events",
    "code": "EVT-001",
    "title": "Logon from 10.0.0.5",
    "review_state": "accepted",
    "tlp": "amber",
    "pap": "amber",
    "tags": [
        {"name": "triage", "color": None, "scope": "incident"},
        {"name": "key", "color": "amber", "scope": "system"},
    ],
    "path": "/incidents/INC-0001/events/EVT-001",
}
BARE = {
    **ROW,
    "type": "evidence",
    "code": "EV-001",
    "title": "Log",
    "review_state": None,
    "tags": [],
}


class RecordsServer(Server):
    prefix = ("records",)


def test_list_sends_filter_untouched_with_paging() -> None:
    flt = 'kind:host -state:rejected "web 01"'
    server = RecordsServer((200, []))
    server.ok("list", "INC-0001", "--filter", flt, "--limit", "20", "--offset", "40")
    assert server.requests[0].url.path == "/api/incidents/INC-0001/records"
    assert server.params() == {"filter": flt, "limit": "20", "offset": "40"}


def test_list_drops_empty_params() -> None:
    server = RecordsServer((200, []))
    server.ok("list", "INC-0001", "--filter", "")
    assert server.params() == {}


def test_list_renders_table() -> None:
    out = RecordsServer((200, [ROW, BARE])).ok("list", "INC-0001")
    for text in (
        "TYPE",
        "REVIEW",
        "TAGS",
        "EVT-001",
        "Logon from 10.0.0.5",
        "triage, key",
        "EV-001",
    ):
        assert text in out


def test_list_json() -> None:
    out = Server((200, [ROW])).ok("--json", "records", "list", "INC-0001")
    assert json.loads(out) == [ROW]


def test_list_422_shows_filter_error() -> None:
    body = {"message": "Invalid.", "errors": {"filter": ['Unknown field "colour" in filter.']}}
    code, out = RecordsServer((422, body)).run("list", "INC-0001", "--filter", "colour:red")
    assert code != 0
    assert 'Unknown field "colour"' in out
