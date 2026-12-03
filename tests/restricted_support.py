from evidence_support import PROVENANCE
from support import Api


def restricted_evidence(api: Api, incident: str, named: list[str]) -> tuple[str, str]:
    """Upload Evidence restricted to `named`; returns its code and sha256."""
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "Memory capture of fs-fin-01",
            "type": "file",
            "collected_at": "2026-11-30T14:30:00Z",
            **PROVENANCE,
            "restricted_to": named,
        },
        files={"file": ("mem.raw", b"restricted bytes")},
    )
    assert response.status_code == 201, response.text
    body = response.json()
    return str(body["code"]), str(body["sha256"])
