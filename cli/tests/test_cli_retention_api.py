"""The CLI retention commands and `--retention-years` against the Laravel API contract."""

import json
from typing import Any

import httpx
import pytest
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.commands import retention
from imladris.cli.main import app
from imladris.cli.output import State

CLOSED = {
    "version": 1,
    "code": "INC-0001",
    "title": "Finance intrusion",
    "closed_at": "2026-12-04T10:00:00Z",
    "set_by": "lead",
    "years": 3,
    "expires_at": "2029-12-04T10:00:00Z",
    "purge": "not_yet",
}
TOMBSTONE: dict[str, Any] = {
    "code": "INC-0001",
    "title": "Finance intrusion",
    "opened_at": "2026-12-01T10:00:00Z",
    "closed_at": "2026-12-04T10:00:00Z",
    "purged_at": "2029-12-05T10:00:00Z",
    "purged_by": "root",
    "retention_years": 3,
    "retention_set_by": "lead",
    "expires_at": "2029-12-04T10:00:00Z",
    "manifest": [{"code": "EV-001", "sha256": "ab" * 32, "size_bytes": 4, "status": "registered"}],
    "manifest_sha256": "cd" * 32,
    "bytes_removed": True,
}


def overview(*tombstones: dict[str, Any]) -> dict[str, Any]:
    return {
        "default_years": 2,
        "allowed_years": [1, 2, 3, 5],
        "closed": [CLOSED],
        "tombstones": list(tombstones),
    }


class Server:
    def __init__(self, *replies: tuple[int, Any]) -> None:
        self.replies = list(replies)
        self.requests: list[httpx.Request] = []

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(request)
        status, body = self.replies.pop(0)
        return httpx.Response(status, json=body)

    def run(self, *args: str) -> tuple[int, str]:
        client = httpx.Client(transport=httpx.MockTransport(self.handle), base_url="http://t")
        state = State(api_factory=lambda *_: CliApi(client))
        result = CliRunner().invoke(app, list(args), obj=state)
        return result.exit_code, result.output

    def sent(self, index: int = 0) -> dict[str, Any]:
        body: dict[str, Any] = json.loads(self.requests[index].content)
        return body


@pytest.fixture(autouse=True)
def quick(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(retention, "POLL_SECONDS", 0)


def test_closing_sends_the_chosen_retention_years() -> None:
    server = Server((200, {"code": "INC-0001", "status": "closed", "version": 4}))
    code, out = server.run(
        "incident-status", "set", "INC-0001", "closed", "--version", "3", "--retention-years", "5"
    )
    assert code == 0, out
    assert server.sent() == {"status": "closed", "version": 3, "reason": "", "retention_years": 5}


def test_status_show_prints_the_retention_period_of_a_closed_incident() -> None:
    incident = {
        "code": "INC-0001",
        "status": "closed",
        "version": 4,
        "retention": {"years": 3, "expires_at": "2029-12-04T10:00:00Z"},
    }
    code, out = Server((200, incident), (200, {"events": []})).run(
        "incident-status", "show", "INC-0001"
    )
    assert code == 0, out
    assert "Retention Period 3 years, expires 2029-12-04" in out


def test_admin_changes_the_retention_period_of_one_incident() -> None:
    changed = {**CLOSED, "years": 5, "expires_at": "2031-12-04T10:00:00Z", "version": 2}
    server = Server((200, {**overview(), "closed": [changed]}))
    code, out = server.run("retention", "set", "INC-0001", "5", "--version", "1")
    assert code == 0, out
    assert (server.requests[0].method, server.requests[0].url.path) == (
        "PUT",
        "/api/admin/retention/incidents/INC-0001",
    )
    assert server.sent() == {"years": 5, "version": 1}
    assert "INC-0001 Retention Period is now 5 years, expires 2031-12-04" in out


def test_stale_retention_version_is_refused() -> None:
    stale = {"message": "This period changed since you read it.", "current": CLOSED}
    code, out = Server((409, stale)).run("retention", "set", "INC-0001", "5", "--version", "1")
    assert code == 1
    assert "changed since you read it" in out


def test_show_default_and_preview() -> None:
    preview = {
        "code": "INC-0001",
        "title": "Finance intrusion",
        "closed_at": CLOSED["closed_at"],
        "expires_at": CLOSED["expires_at"],
        "eligible": False,
        "evidence_items": 2,
        "evidence_bytes": 30,
        "case_data": [{"label": "Findings", "count": 1}],
        "manifest_hashes": 2,
        "manifest_sha256": "cd" * 32,
    }
    server = Server((200, overview()), (200, {**overview(), "default_years": 5}), (200, preview))
    code, out = server.run("retention", "show")
    assert code == 0, out
    assert "3 years" in out
    assert "not yet" in out
    code, out = server.run("retention", "default", "5")
    assert code == 0, out
    assert server.requests[1].method == "PUT"
    assert server.sent(1) == {"years": 5}
    assert "now 5 years" in out
    code, out = server.run("retention", "preview", "INC-0001")
    assert code == 0, out
    assert server.requests[2].url.path == "/api/admin/retention/incidents/INC-0001/purge"
    assert "2 Evidence items, 30 bytes" in out
    assert "1 Findings" in out


def test_purge_confirms_then_waits_for_the_job_to_remove_the_bytes() -> None:
    pending = {**TOMBSTONE, "bytes_removed": False}
    server = Server(
        (202, {"code": "INC-0001"}),
        (200, overview()),
        (200, overview(pending)),
        (200, overview(TOMBSTONE)),
    )
    code, out = server.run("retention", "purge", "INC-0001", "--confirm", "INC-0001")
    assert code == 0, out
    assert server.sent(0) == {"confirm": "INC-0001"}
    assert len(server.requests) == 4
    assert "Bytes removed" in out
    assert "purged 2029-12-05" in out


def test_purge_no_wait_returns_once_queued() -> None:
    server = Server((202, {"code": "INC-0001"}))
    code, out = server.run("retention", "purge", "INC-0001", "--confirm", "INC-0001", "--no-wait")
    assert code == 0, out
    assert "queued" in out
    assert len(server.requests) == 1


def test_purge_gives_up_after_the_timeout() -> None:
    server = Server((202, {"code": "INC-0001"}), (200, overview()))
    code, out = server.run(
        "retention", "purge", "INC-0001", "--confirm", "INC-0001", "--timeout", "0"
    )
    assert code == 1
    assert "repeat `retention purge`" in out
