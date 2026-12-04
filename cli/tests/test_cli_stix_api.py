"""The CLI STIX export and TAXII push against the API contract and a stand-in TAXII server."""

import hashlib
import json
from pathlib import Path
from typing import Any

import httpx
import pytest
from typer.testing import CliRunner

from imladris.cli import exports
from imladris.cli.client import Api as CliApi
from imladris.cli.commands import stix
from imladris.cli.main import app
from imladris.cli.output import State

BASE = "/api/incidents/INC-0001/stix-exports"
JOB: dict[str, Any] = {
    "id": "e1e1",
    "status": "queued",
    "ceiling": "AMBER",
    "sha256": None,
    "omitted_above_ceiling": None,
    "citations_withheld": None,
    "error": None,
}
BUNDLE = {
    "type": "bundle",
    "id": "bundle--1",
    "objects": [{"id": f"identity--{i}"} for i in range(5)],
}
COLLECTION = "https://taxii.example/root/collections/c1/"


class Server:
    def __init__(self, *replies: tuple[int, Any]) -> None:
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
    monkeypatch.setattr(stix, "STATUS_POLL_SECONDS", 0)


def test_export_sends_the_ceiling_follows_the_job_and_checks_the_hash(tmp_path: Path) -> None:
    content = json.dumps(BUNDLE).encode()
    done = {
        **JOB,
        "status": "succeeded",
        "sha256": hashlib.sha256(content).hexdigest(),
        "omitted_above_ceiling": 2,
        "citations_withheld": 1,
    }
    server = Server((202, JOB), (200, done), (200, content))
    target = tmp_path / "out.json"
    code, out = server.run(
        "stix", "export", "INC-0001", "--ceiling", "GREEN", "--output", str(target)
    )
    assert code == 0, out
    assert server.requests[0].url.path == BASE
    assert server.sent(0) == {"ceiling": "GREEN"}
    assert target.read_bytes() == content
    assert "Export Ceiling AMBER: 2 records and 1 Citations left out" in out


def test_export_can_name_individuals_and_refuses_a_download_that_does_not_match(
    tmp_path: Path,
) -> None:
    done = {**JOB, "status": "succeeded", "sha256": "ab" * 32}
    server = Server((202, done), (200, b"tampered"))
    target = tmp_path / "out.json"
    code, out = server.run(
        "stix", "export", "INC-0001", "--name-individuals", "--output", str(target)
    )
    assert code == 1
    assert server.sent(0) == {"name_individuals": True}
    assert "does not match the recorded SHA-256" in out
    assert not target.exists()


def _taxii(monkeypatch: pytest.MonkeyPatch, *replies: tuple[int, Any]) -> Server:
    server = Server(*replies)
    monkeypatch.setattr(
        stix,
        "taxii_client",
        lambda headers, auth: httpx.Client(
            transport=httpx.MockTransport(server.handle), headers=headers, auth=auth
        ),
    )
    return server


def test_push_posts_batches_to_the_collection_and_waits_for_each_status(
    monkeypatch: pytest.MonkeyPatch, tmp_path: Path
) -> None:
    taxii = _taxii(
        monkeypatch,
        (202, {"id": "s1", "status": "pending"}),
        (200, {"id": "s1", "status": "complete", "failure_count": 0}),
        (202, {"id": "s2", "status": "complete", "failure_count": 0}),
    )
    bundle = tmp_path / "bundle.json"
    bundle.write_text(json.dumps(BUNDLE))
    code, out = Server().run(
        "stix", "push", COLLECTION, "--file", str(bundle), "--token", "t0k", "--batch-size", "3"
    )
    assert code == 0, out
    first, status, second = taxii.requests
    assert str(first.url) == f"{COLLECTION}objects/"
    assert first.headers["content-type"] == "application/taxii+json;version=2.1"
    assert first.headers["authorization"] == "Bearer t0k"
    assert len(json.loads(first.content)["objects"]) == 3
    assert str(status.url) == "https://taxii.example/root/status/s1/"
    assert len(json.loads(second.content)["objects"]) == 2
    assert "Pushed 5 objects" in out


def test_push_exports_the_incident_first_and_reports_rejected_objects(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    content = json.dumps(BUNDLE).encode()
    done = {**JOB, "status": "succeeded", "sha256": hashlib.sha256(content).hexdigest()}
    api = Server((202, done), (200, content))
    taxii = _taxii(
        monkeypatch,
        (
            200,
            {
                "id": "s1",
                "status": "complete",
                "failure_count": 1,
                "failures": [{"id": "x", "message": "bad"}],
            },
        ),
    )
    code, out = api.run("stix", "push", COLLECTION, "--code", "INC-0001", "--ceiling", "RED")
    assert code == 1
    assert api.sent(0) == {"ceiling": "RED"}
    assert len(taxii.requests) == 1
    assert "rejected 1 objects" in out


def test_push_needs_exactly_one_source_and_a_collection_url(tmp_path: Path) -> None:
    assert Server().run("stix", "push", COLLECTION)[0] == 1
    bundle = tmp_path / "b.json"
    bundle.write_text(json.dumps(BUNDLE))
    code, out = Server().run("stix", "push", "https://taxii.example/root/", "--file", str(bundle))
    assert code == 1
    assert "collection URL" in out
