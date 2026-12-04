from typing import Any

from evidence_support import upload
from observations_support import HOST, create
from support import Api


def host(api: Api, incident: str, name: str = "fs-fin-01") -> str:
    code: str = create(api, incident, {**HOST, "name": name})["code"]
    return code


def evidence(api: Api, incident: str, **fields: Any) -> str:
    code: str = str(upload(api, incident, **fields)["code"])
    return code


def event(
    api: Api,
    incident: str,
    *,
    user: str = "m.arden",
    expect: int = 201,
    **body: Any,
) -> dict[str, Any]:
    payload = {"description": "svc_backup authenticates over SMB", "time": "2026-11-28T02:25:48Z"}
    response = api.as_(user).post(f"/api/incidents/{incident}/events", json={**payload, **body})
    assert response.status_code == expect, response.text
    out: dict[str, Any] = response.json()
    return out


def skew(
    api: Api, incident: str, host_code: str, seconds: int, ev: str, user: str = "m.arden"
) -> dict[str, Any]:
    response = api.as_(user).put(
        f"/api/incidents/{incident}/hosts/{host_code}/clock-skew",
        json={"offset_seconds": seconds, "citations": [{"evidence": ev}]},
    )
    assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out
