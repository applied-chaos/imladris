from collections.abc import Mapping
from typing import Any

from evidence_support import upload
from observations_support import HOST, create
from support import Api


def finding(
    api: Api,
    incident: str,
    statement: str = "Initial access was via svc_backup",
    user: str = "m.arden",
    **fields: object,
) -> dict[str, Any]:
    response = api.as_(user).post(
        f"/api/incidents/{incident}/findings", json={"statement": statement, **fields}
    )
    assert response.status_code == 201, response.text
    out: dict[str, Any] = response.json()
    return out


def cite(
    api: Api,
    incident: str,
    code: str,
    target: str,
    user: str = "m.arden",
    **fields: object,
) -> Mapping[str, Any]:
    response = api.as_(user).post(
        f"/api/incidents/{incident}/findings/{code}/citations", json={"target": target, **fields}
    )
    assert response.status_code == 201, response.text
    out: Mapping[str, Any] = response.json()
    return out


def get(api: Api, incident: str, code: str, user: str = "m.arden") -> dict[str, Any]:
    response = api.as_(user).get(f"/api/incidents/{incident}/findings/{code}")
    assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out


def evidence(api: Api, incident: str, content: bytes = b"line1\nline2\n") -> str:
    return str(upload(api, incident, content=content)["code"])


def relationship(api: Api, incident: str, *, cites: str | None = None) -> str:
    """RL-nnn between two fresh Observations, optionally citing Evidence `cites`."""
    n = len(api.as_("m.arden").get(f"/api/incidents/{incident}/observations").json())
    if n == 0:
        create(api, incident, HOST)
    ip = create(api, incident, {"kind": "ip_address", "address": f"10.0.0.{n + 1}"})
    body: dict[str, object] = {
        "type": "communicates-with",
        "source": "HO-001",
        "target": ip["code"],
    }
    if cites:
        body["citations"] = [{"evidence": cites}]
    response = api.as_("m.arden").post(f"/api/incidents/{incident}/relationships", json=body)
    assert response.status_code == 201, response.text
    return str(response.json()["code"])
