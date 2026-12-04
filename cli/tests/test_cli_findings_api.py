"""The CLI's findings commands against the Laravel API's contract (ADR 0016)."""

import json
from typing import Any

import httpx
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State

CITATION: dict[str, Any] = {
    "id": "c1c1",
    "target": "EV-001",
    "kind": "evidence",
    "stance": "supports",
    "label": "Log",
    "note": "vpn.log",
    "locator": "line 2",
    "excerpt": "",
    "sha256": "ab" * 32,
    "restricted": False,
    "cited_by": "ann",
    "cited_at": "2026-12-04T10:00:00+00:00",
    "review_state": "accepted",
    "author": "ann",
    "author_kind": "human",
    "version": 2,
}
TREE: dict[str, Any] = {
    "code": "FD-001",
    "kind": "finding",
    "label": "Initial access",
    "counted": True,
    "end": None,
    "children": [
        {
            "code": "EV-001",
            "kind": "evidence",
            "label": "Log",
            "counted": True,
            "end": "evidence",
            "children": [],
        }
    ],
}
SUMMARY: dict[str, Any] = {
    "code": "FD-001",
    "statement": "Initial access",
    "confidence": 85,
    "confidence_label": "high",
    "state": "supported",
    "supported": True,
    "problems": [],
    "why": None,
    "created_by": "ann",
    "author_kind": "human",
    "review_state": "accepted",
    "updated_at": "2026-12-04T10:00:00+00:00",
    "version": 3,
}
DETAIL: dict[str, Any] = {
    **SUMMARY,
    "narrative": "",
    "citations": [CITATION],
    "cited_by": [],
    "support": {
        "state": "supported",
        "supported": True,
        "refuted": False,
        "counted_links": 1,
        "problems": [],
        "refuted_by": [],
        "tree": TREE,
    },
}
Reply = tuple[int, Any]
BASE = "/api/incidents/INC-0001/findings"


class Server:
    def __init__(self, *replies: Reply) -> None:
        self.replies = list(replies)
        self.requests: list[httpx.Request] = []

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(request)
        status, body = self.replies.pop(0)
        return httpx.Response(status, json=body) if body is not None else httpx.Response(status)

    def run(self, *args: str) -> tuple[int, str]:
        client = httpx.Client(transport=httpx.MockTransport(self.handle), base_url="http://t")
        state = State(api_factory=lambda *_: CliApi(client))
        result = CliRunner().invoke(app, ["findings", *args], obj=state)
        return result.exit_code, result.output

    def sent(self, index: int = 0) -> dict[str, Any]:
        body: dict[str, Any] = json.loads(self.requests[index].content)
        return body


def test_add_sends_the_citations_and_reports_support() -> None:
    server = Server((201, DETAIL))
    code, out = server.run(
        "add", "INC-0001", "Initial access", "--confidence", "high", "--cite", "EV-001"
    )
    assert code == 0, out
    assert server.requests[0].url.path == BASE
    assert server.sent() == {
        "statement": "Initial access",
        "narrative": "",
        "confidence": 85,
        "citations": [{"target": "EV-001", "stance": "supports", "locator": "", "excerpt": ""}],
    }
    assert "Recorded FD-001 (supported)" in out


def test_show_prints_the_version_citation_versions_and_support_chain() -> None:
    server = Server((200, DETAIL))
    code, out = server.run("show", "INC-0001", "FD-001")
    assert code == 0, out
    assert "Version      3" in out
    assert "Review State accepted" in out
    assert "c1c1" in out
    assert "FD-001 finding" in out
    assert "EV-001 evidence" in out


def test_list_passes_the_support_filter() -> None:
    counts = {"all": 1, "supported": 1, "unsupported": 0, "refuted": 0, "cycle": 0}
    server = Server((200, {"items": [SUMMARY], "counts": counts}))
    code, out = server.run("list", "INC-0001", "--support", "refuted")
    assert code == 0, out
    assert server.requests[0].url.params["support"] == "refuted"
    assert "1 Findings: 1 supported" in out


def test_edit_needs_the_version_and_sends_it() -> None:
    server = Server((200, DETAIL))
    code, out = server.run("edit", "INC-0001", "FD-001", "--statement", "Better")
    assert code == 2, out
    assert server.requests == []

    code, out = server.run("edit", "INC-0001", "FD-001", "--version", "3", "--statement", "Better")
    assert code == 0, out
    assert server.requests[0].method == "PATCH"
    assert server.sent() == {"statement": "Better", "version": 3}


def test_stale_edit_prints_the_current_finding() -> None:
    server = Server((409, {"message": "The record changed", "current": SUMMARY}))
    code, out = server.run("edit", "INC-0001", "FD-001", "--version", "1", "--statement", "x")
    assert code == 1
    assert "The record changed" in out
    assert '"version": 3' in out


def test_cite_uncite_and_delete_send_versions() -> None:
    server = Server((201, CITATION), (204, None), (204, None))

    code, out = server.run("cite", "INC-0001", "FD-001", "RL-001", "--stance", "refutes")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/FD-001/citations"
    assert server.sent() == {"target": "RL-001", "stance": "refutes", "locator": "", "excerpt": ""}

    code, out = server.run("uncite", "INC-0001", "FD-001", "c1c1", "--version", "2")
    assert code == 0, out
    assert server.requests[1].url.path == f"{BASE}/FD-001/citations/c1c1"
    assert server.requests[1].url.params["version"] == "2"

    code, out = server.run("delete", "INC-0001", "FD-001", "--version", "3")
    assert code == 0, out
    assert server.requests[2].url.params["version"] == "3"
    assert "Removed FD-001" in out
