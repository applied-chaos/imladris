"""The CLI agent and run commands, and the headers every Agent write carries."""

import os
from typing import Any, ClassVar
from unittest import mock

from cli_server import Server

AGENT: dict[str, Any] = {
    "id": "a1",
    "username": "triage-bot",
    "display_name": "Triage bot",
    "active_tokens": 1,
    "open_runs": 0,
    "created_at": "2026-12-10T09:00:00+00:00",
    "default_track": None,
}
TOKEN: dict[str, Any] = {
    "id": "t1",
    "name": "laptop",
    "scopes": ["agent:write"],
    "revoked": False,
    "expires_at": "2027-12-10T09:00:00+00:00",
    "created_at": "2026-12-10T09:00:00+00:00",
}
RUN: dict[str, Any] = {
    "id": "r1",
    "agent_id": "a1",
    "agent": "triage-bot",
    "incident_id": None,
    "incident_reference": "INC-1",
    "model": "claude-x",
    "tools": ["imladris"],
    "purpose": "Triage",
    "opened_at": "2026-12-10T09:00:00+00:00",
    "last_activity_at": "2026-12-10T09:00:00+00:00",
    "closed_at": None,
    "close_reason": None,
}


class AgentServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("agent",)


class RunServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("run",)


class RunFlagServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("--run", "r9", "run")


def test_every_write_carries_a_fresh_idempotency_key() -> None:
    server = AgentServer((201, AGENT), (201, AGENT))
    server.ok("create", "triage-bot", "--name", "Triage bot")
    server.ok("create", "triage-bot", "--name", "Triage bot")
    keys = [r.headers["Idempotency-Key"] for r in server.requests]
    assert len(set(keys)) == 2
    assert all("Agent-Run" not in r.headers for r in server.requests)


def test_reads_send_no_idempotency_key() -> None:
    server = AgentServer((200, {"data": [AGENT], "next_cursor": None}))
    out = server.ok("list")
    assert "Idempotency-Key" not in server.requests[0].headers
    assert "triage-bot" in out


def test_the_run_flag_and_environment_name_the_run_on_every_request() -> None:
    server = RunFlagServer((200, {**RUN, "closed_at": "2026-12-10T10:00:00+00:00"}))
    server.ok("close")
    assert server.requests[0].url.path == "/api/v1/agent-runs/r9/close"
    assert server.requests[0].headers["Agent-Run"] == "r9"

    env = RunServer((200, {"data": [], "next_cursor": None}))
    with mock.patch.dict(os.environ, {"IMLADRIS_RUN": "r7"}):
        env.ok("list")
    assert env.requests[0].headers["Agent-Run"] == "r7"


def test_agent_create_posts_username_and_name() -> None:
    server = AgentServer((201, AGENT))
    out = server.ok("create", "triage-bot", "--name", "Triage bot")
    assert server.sent() == {"username": "triage-bot", "display_name": "Triage bot"}
    assert "triage-bot" in out


def test_agent_create_and_set_track_send_the_default_track() -> None:
    server = AgentServer((201, {**AGENT, "default_track": "defender"}))
    server.ok("create", "edr-bot", "--name", "EDR bot", "--default-track", "defender")
    assert server.sent() == {
        "username": "edr-bot",
        "display_name": "EDR bot",
        "default_track": "defender",
    }
    cleared = AgentServer((200, AGENT))
    out = cleared.ok("set-track", "a1", "none")
    assert cleared.sent() == {"default_track": None}
    assert "default track: none" in out


def test_agent_tokens_lists_without_secrets() -> None:
    server = AgentServer((200, {"data": [TOKEN], "next_cursor": None}))
    out = server.ok("tokens", "a1")
    assert server.requests[0].url.path == "/api/v1/agents/a1/tokens"
    assert "laptop" in out
    assert "agent:write" in out
    assert "2026-12-10 09:00" in out


def test_agent_token_maps_the_scope_and_prints_the_secret_once() -> None:
    server = AgentServer((201, {"token": "SECRET123", "details": TOKEN}))
    out = server.ok("token", "a1", "laptop", "--scope", "write")
    assert server.sent() == {"name": "laptop", "scopes": ["agent:write"]}
    assert "SECRET123" in out
    assert "not be shown again" in out


class AgentServerJson(Server):
    prefix: ClassVar[tuple[str, ...]] = ("--json", "agent")


def test_agent_token_json_includes_the_secret() -> None:
    server = AgentServerJson((201, {"token": "SECRET123", "details": TOKEN}))
    assert "SECRET123" in server.ok("token", "a1", "n", "--scope", "read")


def test_agent_token_rejects_an_unknown_scope() -> None:
    server = AgentServer()
    code, _ = server.run("token", "a1", "laptop", "--scope", "admin")
    assert code != 0
    assert server.requests == []


def test_agent_revoke_deletes_the_token() -> None:
    server = AgentServer((204, b""))
    out = server.ok("revoke", "a1", "t1")
    assert server.requests[0].method == "DELETE"
    assert server.requests[0].url.path == "/api/v1/agents/a1/tokens/t1"
    assert "Revoked t1" in out


def test_run_open_prints_the_id_and_how_to_use_it() -> None:
    server = RunServer((201, RUN))
    out = server.ok(
        "open",
        "--model",
        "claude-x",
        "--purpose",
        "Triage",
        "--tool",
        "imladris",
        "--incident",
        "INC-1",
    )
    assert server.sent() == {
        "model": "claude-x",
        "purpose": "Triage",
        "tools": ["imladris"],
        "incident": "INC-1",
    }
    assert "export IMLADRIS_RUN=r1" in out


def test_run_close_takes_an_id_argument() -> None:
    server = RunServer(
        (200, {**RUN, "closed_at": "2026-12-10T10:00:00+00:00", "close_reason": "explicit"})
    )
    out = server.ok("close", "r1")
    assert server.requests[0].url.path == "/api/v1/agent-runs/r1/close"
    assert "explicit" in out


def test_run_close_without_an_id_or_run_is_refused() -> None:
    server = RunServer()
    with mock.patch.dict(os.environ, {}, clear=False):
        os.environ.pop("IMLADRIS_RUN", None)
        code, out = server.run("close")
    assert code == 1
    assert "IMLADRIS_RUN" in out
    assert server.requests == []


def test_run_list_and_show() -> None:
    server = RunServer((200, {"data": [RUN], "next_cursor": None}), (200, RUN))
    assert "r1" in server.ok("list")
    assert "Triage" in server.ok("show", "r1")


def test_whoami_names_an_agent() -> None:
    class Auth(Server):
        prefix: ClassVar[tuple[str, ...]] = ("auth",)

    me = {
        "id": "a1",
        "username": "triage-bot",
        "display_name": "Triage bot",
        "is_admin": False,
        "kind": "agent",
    }
    assert "Agent" in Auth((200, me)).ok("whoami")
