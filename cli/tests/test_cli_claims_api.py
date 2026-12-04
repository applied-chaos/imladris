"""Relationships, verdicts and reference-links commands against the Laravel API contract."""

import json
from typing import Any

import httpx
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State

CITATION: dict[str, Any] = {
    "id": "c1c1",
    "evidence": "EV-001",
    "evidence_title": "Log",
    "stance": "supports",
    "locator": "line 2",
    "excerpt": "",
    "cited_by": "ann",
    "cited_at": "2026-12-04T10:00:00+00:00",
    "restricted": False,
    "version": 2,
}
VERDICT: dict[str, Any] = {
    "code": "VD-001",
    "observation": "IP-001",
    "observation_name": "203.0.113.9",
    "verdict": "malicious",
    "confidence": 85,
    "confidence_label": "high",
    "review_state": "proposed",
    "created_by": "agent:triage",
    "created_by_agent": True,
    "created_at": "2026-12-04T10:00:00+00:00",
    "citations": [CITATION],
    "version": 1,
}
RELATIONSHIP: dict[str, Any] = {
    "code": "RL-001",
    "type": "resolves-to",
    "source": {"code": "DN-001", "kind": "domain_name", "name": "evil.example"},
    "target": {"code": "IP-001", "kind": "ip_address", "name": "203.0.113.9"},
    "start_time": None,
    "stop_time": None,
    "confidence": None,
    "confidence_label": None,
    "description": "",
    "created_by": "ann",
    "author_kind": "human",
    "review_state": "accepted",
    "created_at": "2026-12-04T10:00:00+00:00",
    "citations": [],
    "version": 1,
}
LINK: dict[str, Any] = {
    "code": "LK-001",
    "type": "uses",
    "source_type": "observation",
    "source": "TA-001",
    "source_name": "HERON-7",
    "reference": {
        "code": "REF-AP-0001",
        "kind": "attack_pattern",
        "name": "Phishing",
        "external_id": "T1566",
    },
    "confidence": None,
    "confidence_label": None,
    "description": "",
    "review_state": "accepted",
    "created_by": "ann",
    "created_at": "2026-12-04T10:00:00+00:00",
    "citations": [],
    "version": 1,
}
BASE = "/api/incidents/INC-0001"


class Server:
    def __init__(self, *replies: tuple[int, Any]) -> None:
        self.replies = list(replies)
        self.requests: list[httpx.Request] = []

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(request)
        status, body = self.replies.pop(0)
        return httpx.Response(status, json=body) if body is not None else httpx.Response(status)

    def run(self, *args: str) -> tuple[int, str]:
        client = httpx.Client(transport=httpx.MockTransport(self.handle), base_url="http://t")
        state = State(api_factory=lambda *_: CliApi(client))
        result = CliRunner().invoke(app, list(args), obj=state)
        return result.exit_code, result.output

    def sent(self) -> dict[str, Any]:
        body: dict[str, Any] = json.loads(self.requests[0].content)
        return body


def test_verdict_add_posts_to_the_observation_with_its_citations() -> None:
    server = Server((201, VERDICT))
    code, out = server.run(
        "verdicts", "add", "INC-0001", "IP-001", "malicious", "--confidence", "high",
        "--cite", "EV-001:line 2",
    )  # fmt: skip
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/observations/IP-001/verdicts"
    sent = server.sent()
    assert sent["verdict"] == "malicious"
    assert sent["citations"] == [{"evidence": "EV-001", "stance": "supports", "locator": "line 2"}]
    assert "Recorded VD-001: IP-001 is malicious (proposed)" in out


def test_verdict_show_marks_agents_and_citations() -> None:
    server = Server((200, VERDICT))
    code, out = server.run("verdicts", "show", "INC-0001", "VD-001")
    assert code == 0, out
    assert "agent:triage (agent)" in out
    assert "EV-001" in out


def test_deletes_send_the_record_version() -> None:
    for command, path in [
        (("verdicts", "delete", "INC-0001", "VD-001"), "verdicts/VD-001"),
        (("relationships", "delete", "INC-0001", "RL-001"), "relationships/RL-001"),
        (("reference-links", "delete", "INC-0001", "LK-001"), "reference-links/LK-001"),
    ]:
        server = Server((204, None))
        code, out = server.run(*command, "--version", "4")
        assert code == 0, out
        assert server.requests[0].method == "DELETE"
        assert server.requests[0].url.path == f"{BASE}/{path}"
        assert server.requests[0].url.params["version"] == "4"


def test_deletes_and_unciting_need_a_version() -> None:
    for command in [
        ("verdicts", "delete", "INC-0001", "VD-001"),
        ("relationships", "uncite", "INC-0001", "RL-001", "c1c1"),
        ("reference-links", "uncite", "INC-0001", "LK-001", "c1c1"),
    ]:
        code, _ = Server().run(*command)
        assert code == 2


def test_uncite_sends_the_citation_version_on_every_claim() -> None:
    for command, path in [
        (("verdicts", "uncite", "INC-0001", "VD-001", "c1c1"), "verdicts/VD-001"),
        (("relationships", "uncite", "INC-0001", "RL-001", "c1c1"), "relationships/RL-001"),
        (("reference-links", "uncite", "INC-0001", "LK-001", "c1c1"), "reference-links/LK-001"),
    ]:
        server = Server((204, None))
        code, out = server.run(*command, "--version", "2")
        assert code == 0, out
        assert server.requests[0].url.path == f"{BASE}/{path}/citations/c1c1"
        assert server.requests[0].url.params["version"] == "2"


def test_relationship_add_and_types_speak_the_api_shape() -> None:
    server = Server((201, RELATIONSHIP))
    code, out = server.run(
        "relationships", "add", "INC-0001", "DN-001", "resolves-to", "IP-001",
        "--from", "2026-12-01T10:00:00Z", "--cite", "EV-001",
    )  # fmt: skip
    assert code == 0, out
    sent = server.sent()
    assert (sent["type"], sent["source"], sent["target"]) == ("resolves-to", "DN-001", "IP-001")
    assert sent["start_time"] == "2026-12-01T10:00:00Z"
    assert sent["citations"][0]["evidence"] == "EV-001"

    types = Server(
        (
            200,
            [
                {
                    "name": "resolves-to",
                    "description": "",
                    "pairs": [["domain_name", "ip_address"]],
                },
                {"name": "related-to", "description": "", "pairs": None},
            ],
        )
    )
    code, out = types.run("relationships", "types", "INC-0001")
    assert code == 0, out
    assert types.requests[0].url.path == f"{BASE}/relationship-types"
    assert "domain_name -> ip_address" in out


def test_reference_link_add_and_list() -> None:
    server = Server((201, LINK))
    code, out = server.run("reference-links", "add", "INC-0001", "TA-001", "uses", "T1566")
    assert code == 0, out
    assert server.sent()["reference"] == "T1566"
    assert "Recorded LK-001 TA-001 uses Phishing (accepted)" in out

    listing = Server((200, [LINK]))
    code, out = listing.run("reference-links", "list", "INC-0001", "--source", "TA-001")
    assert code == 0, out
    assert listing.requests[0].url.params["source"] == "TA-001"
    assert "T1566 Phishing" in out
