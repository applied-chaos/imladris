from typing import Any

from agents_support import as_agent, issue_token
from evidence_support import upload
from fastapi.testclient import TestClient
from observations_support import HOST, create
from support import Api


def agent_client(api: Api, incident: str, **fields: Any) -> TestClient:
    """A client signed in as agent:triage-bot, token issued by j.okafor for `incident`."""
    token = issue_token(api, incident, **fields)["token"]
    return as_agent(api, token)


def proposed_relationship(
    api: Api, incident: str, *, cites: str | None = None, ip: str = "10.9.9.9"
) -> str:
    """An RL-nnn drawn by an Agent, so it starts proposed."""
    if not api.as_("m.arden").get(f"/api/incidents/{incident}/observations").json():
        create(api, incident, HOST)
    target = create(api, incident, {"kind": "ip_address", "address": ip})
    body: dict[str, object] = {
        "type": "communicates-with",
        "source": "HO-001",
        "target": target["code"],
    }
    if cites:
        body["citations"] = [{"evidence": cites}]
    client = agent_client(api, incident)
    response = client.post(f"/api/incidents/{incident}/relationships", json=body)
    assert response.status_code == 201, response.text
    return str(response.json()["code"])


def agent_observation(api: Api, incident: str, body: dict[str, Any]) -> dict[str, Any]:
    """An Observation recorded by an Agent, so it starts proposed."""
    response = agent_client(api, incident).post(
        f"/api/incidents/{incident}/observations", json=body
    )
    assert response.status_code == 201, response.text
    out: dict[str, Any] = response.json()
    return out


def queue(api: Api, incident: str, user: str = "m.arden", **params: str) -> dict[str, Any]:
    response = api.as_(user).get(f"/api/incidents/{incident}/review", params=params)
    assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out


def review(
    api: Api, incident: str, code: str, action: str, user: str = "m.arden", **body: object
) -> dict[str, Any]:
    response = api.as_(user).post(f"/api/incidents/{incident}/review/{code}/{action}", json=body)
    assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out


def evidence(api: Api, incident: str) -> str:
    return str(upload(api, incident, content=b"a\nb\n")["code"])
