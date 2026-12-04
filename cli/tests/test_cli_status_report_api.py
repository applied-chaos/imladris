"""The CLI status, report and incident export commands against the Laravel API contract."""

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
INCIDENT: dict[str, Any] = {"code": "INC-0001", "status": "contained", "version": 3}
STATUS_EVENT = {
    "code": "EVT-001",
    "recorded_time": "2026-12-04T10:00:00Z",
    "author": "ann",
    "description": "Incident status changed from open to contained: Host isolated",
}
REPORT: dict[str, Any] = {
    "code": "RP-001",
    "status": "draft",
    "generated_by": "ann",
    "generated_at": "2026-12-04T10:00:00Z",
    "approved_by": None,
    "approved_at": None,
    "version": 1,
    "content": {
        "banner": "AMBER",
        "findings": [{"code": "FD-001", "text": "Backup account used", "footnotes": [1]}],
        "timeline": [
            {"code": "EVT-001", "time": "2026-11-28T02:25:48Z", "text": "Logon", "footnotes": [2]}
        ],
        "footnotes": [{"n": 1}, {"n": 2}],
        "omitted": {
            "findings_not_supported": 1,
            "findings_refuted": 0,
            "findings_unreviewed": 2,
            "events_not_supported": 0,
            "events_unreviewed": 0,
            "above_ceiling": 2,
            "citations_withheld": 3,
        },
        "ceiling": "AMBER",
    },
}
JOB: dict[str, Any] = {
    "id": "e1e1",
    "status": "queued",
    "sha256": None,
    "error": None,
    "version": 1,
}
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


def test_status_show_lists_the_changes_from_the_timeline() -> None:
    server = Server((200, INCIDENT), (200, {"events": [STATUS_EVENT]}))
    code, out = server.run("incident-status", "show", "INC-0001")
    assert code == 0, out
    assert server.requests[1].url.params["kind"] == "incident_status"
    assert "INC-0001 is contained (version 3)" in out
    assert "Host isolated" in out


def test_status_show_says_a_closed_incident_is_read_only() -> None:
    server = Server((200, {**INCIDENT, "status": "closed"}), (200, {"events": []}))
    code, out = server.run("incident-status", "show", "INC-0001")
    assert code == 0, out
    assert "read-only until a Lead reopens it" in out


def test_status_set_and_reopen_send_the_version_and_the_reason() -> None:
    server = Server((200, {**INCIDENT, "status": "closed", "version": 4}), (200, INCIDENT))
    code, out = server.run(
        "incident-status", "set", "INC-0001", "closed", "--version", "3", "--note", "Done"
    )
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/status"
    assert server.sent(0) == {"status": "closed", "version": 3, "reason": "Done"}
    assert "INC-0001 is now closed (version 4)" in out

    code, out = server.run("incident-status", "reopen", "INC-0001", "--version", "4")
    assert code == 0, out
    assert server.sent(1) == {"status": "open", "version": 4, "reason": ""}


def test_status_set_needs_the_version() -> None:
    code, out = Server().run("incident-status", "set", "INC-0001", "closed")
    assert code == 2
    assert "--version" in out


def test_report_generate_prints_what_it_includes_and_leaves_out() -> None:
    server = Server((201, REPORT))
    code, out = server.run("report", "generate", "INC-0001")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/reports"
    assert "RP-001 draft (version 1), TLP:AMBER" in out
    assert "FD-001  Backup account used [1]" in out
    assert "Left out: 1 Findings not Supported" in out


def test_report_generate_prints_the_ceiling_and_what_it_held_back() -> None:
    server = Server((201, REPORT))
    code, out = server.run("report", "generate", "INC-0001", "--ceiling", "GREEN")
    assert code == 0, out
    assert server.sent() == {"ceiling": "GREEN"}
    assert "Export Ceiling TLP:AMBER: 2 statements and 3 cited records left out" in out

    server = Server((201, REPORT))
    assert server.run("report", "generate", "INC-0001")[0] == 0
    assert server.sent() == {}


def test_report_approve_sends_the_version() -> None:
    approved = {**REPORT, "status": "approved", "approved_by": "lee", "version": 2}
    server = Server((200, approved))
    code, out = server.run("report", "approve", "INC-0001", "RP-001", "--version", "1")
    assert code == 0, out
    assert server.sent() == {"version": 1}
    assert "RP-001 approved, approved by lee" in out


def test_report_export_follows_the_job_downloads_and_checks_the_hash(tmp_path: Path) -> None:
    content = b"# INC-0001 Incident Report\n"
    done = {**JOB, "status": "succeeded", "sha256": hashlib.sha256(content).hexdigest()}
    server = Server((202, JOB), (200, {**JOB, "status": "running"}), (200, done), (200, content))
    target = tmp_path / "report.md"
    code, out = server.run(
        "report", "export", "INC-0001", "RP-001", "--format", "markdown", "--output", str(target)
    )
    assert code == 0, out
    assert server.sent(0) == {"format": "markdown"}
    assert server.requests[3].url.path == f"{BASE}/reports/RP-001/exports/e1e1/download"
    assert target.read_bytes() == content
    assert hashlib.sha256(content).hexdigest() in out


def test_report_export_refuses_a_download_that_does_not_match_the_recorded_hash(
    tmp_path: Path,
) -> None:
    done = {**JOB, "status": "succeeded", "sha256": "ab" * 32}
    server = Server((202, done), (200, b"tampered"))
    target = tmp_path / "report.pdf"
    code, out = server.run(
        "report", "export", "INC-0001", "RP-001", "--format", "pdf", "--output", str(target)
    )
    assert code == 1
    assert "does not match the recorded SHA-256" in out
    assert not target.exists()


def test_report_export_reports_a_failed_job_and_unknown_formats() -> None:
    server = Server((202, {**JOB, "status": "failed", "error": "The export stopped"}))
    code, out = server.run("report", "export", "INC-0001", "RP-001", "--format", "pdf")
    assert code == 1
    assert "The export stopped" in out
    code, out = Server().run("report", "export", "INC-0001", "RP-001", "--format", "docx")
    assert code == 2


def test_incident_export_writes_the_bundle(tmp_path: Path) -> None:
    content = json.dumps({"bundle_version": "2.0", "source": "x", "records": []}).encode()
    done = {**JOB, "status": "succeeded", "sha256": hashlib.sha256(content).hexdigest()}
    server = Server((202, JOB), (200, done), (200, content))
    target = tmp_path / "bundle.json"
    code, out = server.run("incidents", "export", "INC-0001", "--output", str(target))
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/bundle-exports"
    assert server.requests[2].url.path == f"{BASE}/bundle-exports/e1e1/download"
    assert target.read_bytes() == content


def test_report_exports_lists_past_exports() -> None:
    row = {
        "format": "pdf",
        "status": "succeeded",
        "requested_at": "2026-12-04T10:00:00Z",
        "exported_by": "ann",
        "sha256": "ab" * 32,
    }
    server = Server((200, [row]))
    code, out = server.run("report", "exports", "INC-0001", "RP-001")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/reports/RP-001/exports"
    assert "pdf" in out
