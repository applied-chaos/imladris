"""Markings and the Export Ceiling against the Laravel API contract."""

import hashlib
import json
from pathlib import Path
from typing import Any

import httpx
import pytest
from typer.testing import CliRunner

from imladris.cli import exports
from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State

BASE = "/api/incidents/INC-0001"
Reply = tuple[int, Any]


class Server:
    def __init__(self, *replies: Reply) -> None:
        self.replies = list(replies)
        self.requests: list[httpx.Request] = []

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(request)
        status, body = self.replies.pop(0)
        return (
            httpx.Response(status, content=body)
            if isinstance(body, bytes)
            else httpx.Response(status, json=body)
        )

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
    monkeypatch.setattr(exports, "POLL_SECONDS", 0)


def test_markings_set_sends_the_version_and_only_the_markings_given() -> None:
    marks = {"code": "HO-001", "tlp": "RED", "pap": "AMBER", "version": 2}
    server = Server((200, marks))
    code, out = server.run(
        "markings", "set", "INC-0001", "HO-001", "--version", "1", "--tlp", "RED"
    )
    assert code == 0, out
    assert server.requests[0].method == "PUT"
    assert server.requests[0].url.path == f"{BASE}/records/HO-001/markings"
    assert server.sent() == {"version": 1, "tlp": "RED"}
    assert "HO-001 is TLP:RED PAP:AMBER (version 2)" in out


def test_markings_set_needs_a_version_and_a_marking() -> None:
    code, out = Server().run("markings", "set", "INC-0001", "HO-001", "--tlp", "RED")
    assert code == 2
    assert "--version" in out
    code, out = Server().run("markings", "set", "INC-0001", "HO-001", "--version", "1")
    assert code == 1
    assert "--tlp or --pap" in out


def test_markings_set_explains_a_refused_loosening() -> None:
    server = Server((403, {"message": "Only a Lead may loosen a marking"}))
    code, out = server.run(
        "markings", "set", "INC-0001", "HO-001", "--version", "1", "--tlp", "GREEN"
    )
    assert code != 0
    assert "Only a Lead may loosen a marking" in out


def test_timeline_export_sends_the_ceiling_and_reports_what_was_left_out(tmp_path: Path) -> None:
    content = b"{}"
    job = {"id": "e1", "status": "queued", "sha256": None, "error": None, "version": 1}
    done = {
        **job,
        "status": "succeeded",
        "sha256": hashlib.sha256(content).hexdigest(),
        "omitted_above_ceiling": 4,
    }
    server = Server((202, job), (200, done), (200, content))
    target = tmp_path / "t.json"
    code, out = server.run(
        "timeline", "export", "INC-0001", "--format", "json", "--ceiling", "GREEN",
        "--output", str(target),
    )  # fmt: skip
    assert code == 0, out
    assert server.sent(0)["ceiling"] == "GREEN"
    assert "4 records left out above the Export Ceiling" in out


def test_timeline_export_without_a_ceiling_leaves_it_to_the_server() -> None:
    server = Server((202, {"id": "e1", "status": "failed", "error": "boom"}))
    code, _ = server.run("timeline", "export", "INC-0001", "--format", "csv")
    assert code != 0
    assert "ceiling" not in server.sent(0)
