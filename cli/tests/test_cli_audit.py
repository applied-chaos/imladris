"""The CLI audit commands against the Laravel API contract."""

import json
from pathlib import Path
from typing import Any, ClassVar

from cli_server import Server

ENTRY: dict[str, Any] = {
    "sequence": 1,
    "incident_reference": "INC-1",
    "occurred_at": "2026-12-09T10:00:00+00:00",
    "author_id": "77aa",
    "author": "root",
    "entity_type": "incidents",
    "entity_id": "0a1b",
    "action": "created",
    "before": None,
    "after": {"title": "Phishing wave"},
}
LATER: dict[str, Any] = {
    **ENTRY,
    "sequence": 2,
    "author_id": None,
    "author": None,
    "action": "exported",
}


class AuditServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("audit",)


def test_export_prints_every_page_as_one_json_array() -> None:
    server = AuditServer(
        (200, {"data": [ENTRY], "next_cursor": "abc"}),
        (200, {"data": [LATER], "next_cursor": None}),
    )
    out = server.ok("export", "INC-1")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/audit-export"
    assert server.params(1) == {"cursor": "abc"}
    assert [e["sequence"] for e in json.loads(out)] == [1, 2]


def test_export_writes_a_file_and_says_how_many_entries(tmp_path: Path) -> None:
    server = AuditServer((200, {"data": [ENTRY, LATER], "next_cursor": None}))
    target = tmp_path / "inc-1.json"
    out = server.ok("export", "INC-1", "--out", str(target))
    assert json.loads(target.read_text())[1]["action"] == "exported"
    assert "2 entries" in out
    assert str(target) in out


def test_export_by_a_non_administrator_prints_the_refusal() -> None:
    server = AuditServer((403, {"message": "Requires an Admin"}))
    code, out = server.run("export", "INC-1")
    assert code == 1
    assert "Requires an Admin" in out


def test_export_can_be_limited_to_the_one_incident() -> None:
    server = AuditServer(
        (200, {"data": [ENTRY], "next_cursor": None}),
        (200, {"data": [ENTRY], "next_cursor": None}),
    )
    server.ok("export", "INC-1")
    server.ok("export", "INC-1", "--no-descendants")
    assert server.params(0) == {}
    assert server.params(1) == {"descendants": "false"}
