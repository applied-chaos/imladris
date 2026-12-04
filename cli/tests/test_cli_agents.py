"""The CLI's agent token commands against the Laravel API's contract (ADR 0014)."""

import json
from typing import Any

import httpx
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State

TOKEN_ID = "0198a4e0-0000-7000-8000-000000000001"
TOKEN = {
    "id": TOKEN_ID,
    "agent": "agent:triage-bot",
    "issued_by": "lead",
    "issued_at": "2026-12-04T10:00:00+00:00",
    "expires_at": "2026-12-06T10:00:00+00:00",
    "revoked_at": None,
    "last_used_at": None,
    "use_count": 0,
    "status": "active",
    "version": 1,
}


class Server:
    def __init__(self, status: int, body: Any) -> None:
        self.status, self.body = status, body
        self.requests: list[httpx.Request] = []

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(request)
        return (
            httpx.Response(204)
            if self.status == 204
            else httpx.Response(self.status, json=self.body)
        )

    def run(self, *args: str) -> tuple[int, str]:
        client = httpx.Client(transport=httpx.MockTransport(self.handle), base_url="http://t")
        state = State(api_factory=lambda *_: CliApi(client))
        result = CliRunner().invoke(app, list(args), obj=state)
        return result.exit_code, result.output


def test_issue_posts_the_agent_and_expiry_and_prints_the_token_once() -> None:
    server = Server(201, {**TOKEN, "token": "secret-jwt"})

    code, output = server.run("agents", "issue", "INC-0001", "agent:triage-bot", "--days", "2")

    assert code == 0, output
    request = server.requests[0]
    assert (request.method, request.url.path) == ("POST", "/api/incidents/INC-0001/agent-tokens")
    body = json.loads(request.content)
    assert body["agent"] == "agent:triage-bot"
    assert body["expires_at"]
    assert "secret-jwt" in output
    assert "active" in output


def test_list_shows_status_and_never_a_token() -> None:
    server = Server(200, [{**TOKEN, "status": "revoked", "version": 2}])

    code, output = server.run("agents", "list", "INC-0001")

    assert code == 0, output
    assert "revoked" in output
    assert "agent:triage-bot" in output


def test_revoke_sends_the_version_and_requires_it() -> None:
    server = Server(204, None)

    code, output = server.run("agents", "revoke", "INC-0001", TOKEN_ID, "--version", "1")

    assert code == 0, output
    request = server.requests[0]
    assert request.method == "DELETE"
    assert request.url.path == f"/api/incidents/INC-0001/agent-tokens/{TOKEN['id']}"
    assert request.url.params["version"] == "1"
    assert server.run("agents", "revoke", "INC-0001", TOKEN_ID)[0] == 2
