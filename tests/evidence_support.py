import hashlib
from typing import Any

from support import Api

LOG = b"2026-11-28T02:13:07Z ACCEPT user=svc_backup src=185.220.101.47\n" * 3
LOG_SHA = hashlib.sha256(LOG).hexdigest()
PROVENANCE = {
    "source_system": "fw-edge-02 syslog export",
    "collection_method": "Exported from the appliance console",
}


def make_incident(api: Api) -> str:
    """INC-0001: j.okafor Lead, m.arden Analyst, r.lindqvist Viewer."""
    api.sign_in("m.arden", "r.lindqvist", "k.mensah")
    response = api.as_("j.okafor").post(
        "/api/incidents",
        json={
            "title": "Finance file-server intrusion",
            "members": [
                {"username": "m.arden", "role": "analyst"},
                {"username": "r.lindqvist", "role": "viewer"},
            ],
        },
    )
    code: str = response.json()["code"]
    return code


def upload(
    api: Api,
    incident: str,
    *,
    user: str = "m.arden",
    content: bytes = LOG,
    filename: str = "vpn-auth.log",
    **fields: str,
) -> dict[str, object]:
    data = {
        "title": "VPN authentication log",
        "type": "log_extract",
        **PROVENANCE,
        "collected_at": "2026-11-29T01:12:00Z",
        **fields,
    }
    response = api.as_(user).post(
        f"/api/incidents/{incident}/evidence", data=data, files={"file": (filename, content)}
    )
    assert response.status_code == 201, response.text
    body: dict[str, object] = response.json()
    return body


def test_upload_stores_the_bytes_under_their_sha256_and_returns_them_intact(
    api: Api, incident: str
) -> None:
    ev = upload(api, incident)

    assert ev["code"] == "EV-001"
    assert ev["sha256"] == LOG_SHA
    assert ev["size_bytes"] == len(LOG)
    assert ev["filename"] == "vpn-auth.log"
    assert ev["storage"] == "stored"
    assert ev["collected_by"] == "m.arden"
    assert ev["saved_by"] == "m.arden"

    content = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/evidence/EV-001/content")
    assert content.status_code == 200
    assert content.content == LOG
    assert content.headers["content-disposition"].startswith("attachment")
    assert content.headers["x-content-type-options"] == "nosniff"


def custody(
    api: Api, incident: str, code: str = "EV-001", user: str = "m.arden"
) -> list[dict[str, Any]]:
    response = api.as_(user).get(f"/api/incidents/{incident}/evidence/{code}/custody")
    assert response.status_code == 200
    entries: list[dict[str, Any]] = response.json()
    return entries


def audit(api: Api, incident: str, user: str) -> list[dict[str, Any]]:
    response = api.as_(user).get(f"/api/incidents/{incident}/audit")
    assert response.status_code == 200
    entries: list[dict[str, Any]] = response.json()
    return entries
