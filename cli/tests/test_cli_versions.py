"""The CLI's incident and member commands against the Laravel API's version contract (ADR 0016)."""

import json
from typing import Any

import httpx
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State

INCIDENT = {
    "code": "INC-0001",
    "title": "Finance intrusion",
    "summary": "Reported by IT",
    "status": "open",
    "your_role": "lead",
    "default_tlp": "AMBER",
    "default_pap": "AMBER",
    "version": 3,
    "created_at": "2026-12-04T10:00:00+00:00",
    "last_activity_at": "2026-12-04T10:00:00+00:00",
    "counts": {"members": 1},
}
MEMBER = {
    "username": "ann",
    "display_name": "Ann",
    "role": "analyst",
    "added_by": "lead",
    "added_at": "2026-12-04T10:00:00+00:00",
    "version": 2,
    "tlp": None,
    "pap": None,
}


class Server:
    """Records requests and answers with canned bodies, as the Laravel API would."""

    def __init__(self, status: int, body: Any) -> None:
        self.status, self.body = status, body
        self.requests: list[httpx.Request] = []

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(request)
        if self.status == 204:
            return httpx.Response(204)
        return httpx.Response(self.status, json=self.body)

    def run(self, *args: str) -> tuple[int, str]:
        client = httpx.Client(transport=httpx.MockTransport(self.handle), base_url="http://t")
        state = State(api_factory=lambda *_: CliApi(client))
        result = CliRunner().invoke(app, list(args), obj=state)
        return result.exit_code, result.output


def sent(server: Server) -> dict[str, Any]:
    body: dict[str, Any] = json.loads(server.requests[0].content)
    return body


def test_incident_update_sends_the_version_and_only_the_changed_fields() -> None:
    server = Server(200, INCIDENT)

    code, output = server.run(
        "incidents", "update", "INC-0001", "--version", "3", "--title", "Finance breach"
    )

    assert code == 0, output
    assert (server.requests[0].method, server.requests[0].url.path) == (
        "PATCH",
        "/api/incidents/INC-0001",
    )
    assert sent(server) == {"version": 3, "title": "Finance breach"}
    assert "version 3 · TLP AMBER · PAP AMBER" in output


def test_incident_update_requires_the_version() -> None:
    server = Server(200, INCIDENT)

    code, _ = server.run("incidents", "update", "INC-0001", "--title", "x")

    assert code == 2
    assert server.requests == []


def test_incident_create_passes_default_markings() -> None:
    server = Server(201, INCIDENT)

    code, output = server.run("incidents", "create", "T", "--tlp", "RED", "--pap", "GREEN")

    assert code == 0, output
    assert sent(server)["default_tlp"] == "RED"
    assert sent(server)["default_pap"] == "GREEN"


def test_a_stale_incident_save_prints_the_current_record_and_fails() -> None:
    server = Server(409, {"message": "The record changed.", "current": INCIDENT})

    code, output = server.run("incidents", "update", "INC-0001", "--version", "1", "--title", "x")

    assert code == 1
    assert "409: The record changed." in output
    assert '"version": 3' in output


def test_member_role_change_and_removal_send_the_member_version() -> None:
    changed = Server(200, [MEMBER])
    code, output = changed.run("members", "set-role", "INC-0001", "ann", "viewer", "--version", "2")
    assert code == 0, output
    assert sent(changed) == {"role": "viewer", "version": 2}
    assert "ann" in output

    removed = Server(204, None)
    code, output = removed.run("members", "remove", "INC-0001", "ann", "--version", "2")
    assert code == 0, output
    assert removed.requests[0].method == "DELETE"
    assert removed.requests[0].url.params["version"] == "2"


def test_a_stale_member_save_prints_the_current_member() -> None:
    server = Server(409, {"message": "The record changed.", "current": MEMBER})

    code, output = server.run("members", "set-role", "INC-0001", "ann", "viewer", "--version", "1")

    assert code == 1
    assert '"version": 2' in output
    assert '"role": "analyst"' in output


def test_validation_errors_from_the_api_are_listed() -> None:
    server = Server(422, {"message": "The given data was invalid.", "errors": {"role": ["bad"]}})

    code, output = server.run("members", "add", "INC-0001", "ann")

    assert code == 1
    assert "422: The given data was invalid.; bad" in output
