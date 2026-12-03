import json
from typing import Any

from agents_support import as_agent, issue_token
from fastapi.testclient import TestClient
from support import Api

JSON = "application/json"
NDJSON = "application/x-ndjson"


def bundle(*records: dict[str, Any], source: str = "EDR export") -> dict[str, Any]:
    return {"bundle_version": "1.0", "source": source, "records": list(records)}


def host(local: str = "h1", name: str = "wks-fin-14") -> dict[str, Any]:
    return {"type": "observation", "id": local, "data": {"kind": "host", "name": name}}


def ip(local: str = "ip1", address: str = "10.20.4.11") -> dict[str, Any]:
    return {"type": "observation", "id": local, "data": {"kind": "ip_address", "address": address}}


def comms(local: str = "r1", source: str = "h1", target: str = "ip1") -> dict[str, Any]:
    return {
        "type": "relationship",
        "id": local,
        "relationship_type": "communicates-with",
        "source": source,
        "target": target,
    }


def event(local: str = "e1", **fields: Any) -> dict[str, Any]:
    return {
        "type": "event",
        "id": local,
        "description": "Scheduled task created",
        "time": "2026-11-28T02:13:07Z",
        "observations": ["h1"],
        **fields,
    }


def send(
    client: TestClient, incident: str, body: dict[str, Any] | bytes, content_type: str = JSON
) -> Any:
    data = body if isinstance(body, bytes) else json.dumps(body).encode()
    return client.post(
        f"/api/incidents/{incident}/imports", content=data, headers={"content-type": content_type}
    )


def load(api: Api, incident: str, body: dict[str, Any], user: str = "m.arden") -> dict[str, Any]:
    response = send(api.as_(user), incident, body)
    assert response.status_code in (200, 201), response.text
    out: dict[str, Any] = response.json()
    return out


def importer(api: Api, incident: str, **fields: Any) -> TestClient:
    """A client signed in as agent:edr-import, with the import scope."""
    token = issue_token(
        api, incident, agent="agent:edr-import", scopes=["read", "import"], **fields
    )["token"]
    return as_agent(api, token)


def listing(api: Api, incident: str, path: str, user: str = "m.arden") -> Any:
    response = api.as_(user).get(f"/api/incidents/{incident}/{path}")
    assert response.status_code == 200, response.text
    return response.json()
