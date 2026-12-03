from datetime import UTC, datetime, timedelta
from typing import Any

from fastapi.testclient import TestClient
from support import Api


def in_days(days: int) -> str:
    return (datetime.now(UTC) + timedelta(days=days)).isoformat()


def issue_token(
    api: Api,
    incident: str,
    agent: str = "agent:triage-bot",
    user: str = "j.okafor",
    days: int = 30,
    **fields: object,
) -> dict[str, Any]:
    response = api.as_(user).post(
        f"/api/incidents/{incident}/agent-tokens",
        json={"agent": agent, "expires_at": in_days(days), **fields},
    )
    assert response.status_code == 201, response.text
    out: dict[str, Any] = response.json()
    return out


def as_agent(api: Api, token: str) -> TestClient:
    api.client.headers["Authorization"] = f"Bearer {token}"
    return api.client
