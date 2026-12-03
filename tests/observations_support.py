from collections.abc import Mapping
from typing import Any

from evidence_support import PROVENANCE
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


def link(
    api: Api, incident: str, body: Mapping[str, object], user: str = "m.arden"
) -> tuple[int, dict[str, Any]]:
    response = api.as_(user).post(f"/api/incidents/{incident}/relationships", json=body)
    return response.status_code, response.json()


def evidence(api: Api, incident: str, content: bytes = b"line1\nline2\n") -> str:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "Log",
            "type": "log_extract",
            "collected_at": "2026-11-29T01:12:00Z",
            **PROVENANCE,
        },
        files={"file": ("a.log", content)},
    )
    assert response.status_code == 201, response.text
    code: str = response.json()["code"]
    return code
