import json
from typing import Any

from evidence_support import make_incident, upload
from report_support import export, scenario
from restricted_support import restricted_evidence
from review_support import agent_client
from support import Api

from imladris.server.features.imports.bundle import BUNDLE_VERSION, parse_bundle


def exported(api: Api, incident: str, user: str = "j.okafor") -> dict[str, Any]:
    out: dict[str, Any] = json.loads(export(api, incident, "json", user).content)
    return out


def rich_incident(api: Api, incident: str) -> None:
    scenario(api, incident)
    m = api.as_("m.arden")
    base = f"/api/incidents/{incident}"
    assert (
        m.post(
            f"{base}/events",
            json={
                "description": "RDP session to fs-fin-01",
                "time": "2026-11-28T02:31:00Z",
                "observations": ["HO-001"],
                "citations": [{"evidence": "EV-001", "locator": "line 3"}],
            },
        ).status_code
        == 201
    )
    assert (
        m.post(
            f"{base}/observations/HO-001/verdicts",
            json={"verdict": "malicious", "citations": [{"evidence": "EV-002"}]},
        ).status_code
        == 201
    )
    assert (
        m.post(f"{base}/findings/FD-001/citations", json={"target": "EVT-004"}).status_code == 201
    )


def reimport(api: Api, source: str) -> str:
    bundle = export(api, source, "json", "j.okafor").content
    target = make_incident(api)
    upload(api, target, content=b"vpn log\n", filename="vpn-auth.log", title="VPN log")
    upload(api, target, content=b"helpdesk\n", filename="helpdesk.csv", title="Helpdesk export")
    response = api.as_("m.arden").post(
        f"/api/incidents/{target}/imports",
        content=bundle,
        headers={"content-type": "application/json"},
    )
    assert response.status_code == 201, response.text
    return target


def test_the_export_is_an_import_bundle_of_every_live_claim(api: Api, incident: str) -> None:
    rich_incident(api, incident)

    bundle = parse_bundle(json.dumps(exported(api, incident)).encode(), "application/json")

    kinds = [r.type for r in bundle.records]
    assert bundle.bundle_version == BUNDLE_VERSION
    assert bundle.source == f"imladris export of {incident}"
    assert kinds.count("finding") == 3
    assert kinds.count("event") == 3  # opening and status Events are system records
    assert kinds.count("verdict") == 1
    assert kinds.count("relationship") == 1
    assert {r.id for r in bundle.records if r.type == "observation"} == {"obs:HO-001", "obs:IP-001"}


def test_proposed_claims_are_exported_with_their_review_state(api: Api, incident: str) -> None:
    scenario(api, incident)
    agent_client(api, incident).post(
        f"/api/incidents/{incident}/events",
        json={"description": "Agent guess", "time": "2026-11-28T04:00:00Z"},
    )

    records = {
        r.get("description", r.get("statement")): r for r in exported(api, incident)["records"]
    }

    assert records["Agent guess"]["review_state"] == "proposed"
    assert records["Proposed by an agent"]["review_state"] == "proposed"
    assert records["Data left the network"]["review_state"] == "accepted"


def test_only_a_lead_can_export_the_whole_incident(api: Api, incident: str) -> None:
    scenario(api, incident)
    url = f"/api/incidents/{incident}/report/export"

    for user in ("m.arden", "r.lindqvist"):
        assert api.as_(user).post(url, json={"format": "json"}).status_code == 403
        assert api.as_(user).post(url, json={"format": "markdown"}).status_code == 200
    assert api.as_("j.okafor").post(url, json={"format": "json"}).status_code == 200


def test_the_export_reimports_into_a_new_incident_with_the_same_content(
    api: Api, incident: str
) -> None:
    rich_incident(api, incident)
    target = reimport(api, incident)

    def view(code: str) -> dict[str, Any]:
        m = api.as_("m.arden")
        base = f"/api/incidents/{code}"
        return {
            "observations": sorted(o["name"] for o in m.get(f"{base}/observations").json()),
            "findings": sorted(f["statement"] for f in m.get(f"{base}/findings").json()["items"]),
            "supported": sorted(
                f["statement"] for f in m.get(f"{base}/findings?support=supported").json()["items"]
            ),
            "events": sorted(
                e["description"]
                for e in m.get(f"{base}/timeline").json()["events"]
                if not e["system"]
            ),
        }

    source = view(incident)
    assert view(target) == source
    assert view(target)["supported"] == ["Initial access was via the VPN account svc_backup"]


def test_restricted_evidence_excerpts_are_not_exported(api: Api, incident: str) -> None:
    scenario(api, incident)
    code, _ = restricted_evidence(api, incident, named=["j.okafor"])
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/findings/FD-001/citations",
        json={"target": code, "locator": "offset 0x1f", "excerpt": "secret excerpt"},
    )

    text = export(api, incident, "json", "j.okafor").text

    assert "secret excerpt" not in text
    assert "offset 0x1f" not in text
