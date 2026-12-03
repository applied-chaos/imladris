from collections.abc import Mapping
from typing import Any

from support import Api


def create(
    api: Api, incident: str, body: Mapping[str, object], user: str = "m.arden"
) -> dict[str, Any]:
    response = api.as_(user).post(f"/api/incidents/{incident}/observations", json=body)
    assert response.status_code == 201, response.text
    out: dict[str, Any] = response.json()
    return out


HOST: dict[str, object] = {
    "kind": "host",
    "name": "fs-fin-01",
    "os": "Windows Server 2019",
    "host_type": "virtual",
}
