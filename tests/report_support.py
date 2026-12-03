from typing import Any

import httpx2
from events_support import event
from evidence_support import upload
from findings_support import cite, finding, relationship
from review_support import agent_client
from support import Api


def preview(api: Api, incident: str, user: str = "m.arden") -> dict[str, Any]:
    response = api.as_(user).get(f"/api/incidents/{incident}/report")
    assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out


def scenario(
    api: Api, incident: str, statement: str = "Initial access was via the VPN account svc_backup"
) -> None:
    """FD-001 supported (cites RL-001, refuted by EV-002), FD-002 unsupported, FD-003 proposed.

    EV-001 vpn log, EV-002 helpdesk export. EVT-002 cites EV-001, EVT-003 cites nothing.
    """
    upload(api, incident, content=b"vpn log\n", filename="vpn-auth.log", title="VPN log")
    upload(api, incident, content=b"helpdesk\n", filename="helpdesk.csv", title="Helpdesk export")
    rl = relationship(api, incident, cites="EV-001")
    finding(api, incident, statement)
    cite(api, incident, "FD-001", rl, locator="lines 1-3")
    cite(api, incident, "FD-001", "EV-001", locator="line 2")
    cite(api, incident, "FD-001", "EV-002", stance="refutes", excerpt="password rotated")
    finding(api, incident, "Data left the network")
    agent_client(api, incident).post(
        f"/api/incidents/{incident}/findings", json={"statement": "Proposed by an agent"}
    )
    event(
        api,
        incident,
        description="VPN sign-in as svc_backup",
        time="2026-11-28T02:13:00Z",
        citations=[{"evidence": "EV-001", "locator": "line 2"}],
    )
    event(api, incident, description="4.2 GB outbound", time="2026-11-28T03:05:00Z")


def export(api: Api, incident: str, format_: str, user: str = "m.arden") -> httpx2.Response:
    response = api.as_(user).post(
        f"/api/incidents/{incident}/report/export", json={"format": format_}
    )
    assert response.status_code == 200, response.text
    return response
