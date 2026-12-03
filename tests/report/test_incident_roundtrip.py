import json
from typing import Any

from events_support import event, skew
from evidence_support import make_incident, upload
from findings_support import cite
from observations_support import create
from reference_data_support import load, load_patterns
from report_support import export, scenario
from review_support import agent_client, proposed_relationship, review
from support import Api

HELPDESK = b"helpdesk\n"
VPN = b"vpn log\n"


def exported(api: Api, incident: str) -> dict[str, Any]:
    out: dict[str, Any] = json.loads(export(api, incident, "json", "j.okafor").content)
    return out


def full_incident(api: Api, incident: str) -> None:
    """Every record type: claims in each Review State, Clock Skew, Reference links, Citations."""
    scenario(api, incident)
    load(api)
    load_patterns(api, "T1567.002")
    m = api.as_("m.arden")
    base = f"/api/incidents/{incident}"
    ta = create(api, incident, {"kind": "threat_actor", "name": "Unidentified Threat Actor"})
    link = m.post(
        f"{base}/reference-links",
        json={
            "type": "attributed-to",
            "source": ta["code"],
            "reference": "REF-IS-01",
            "confidence": 50,
            "description": "TTP overlap",
            "citations": [{"evidence": "EV-001", "locator": "line 1"}],
        },
    )
    assert link.status_code == 201, link.text
    uses = m.post(
        f"{base}/reference-links",
        json={"type": "uses", "source": "FD-001", "reference": "T1567.002"},
    )
    assert uses.status_code == 201, uses.text
    event(
        api,
        incident,
        description="Upload to cloud storage",
        time="2026-11-28T03:10:00Z",
        observations=["HO-001"],
        attack_patterns=["T1110.003"],
    )
    skew(api, incident, "HO-001", 192, "EV-001")
    cited = m.post(
        f"{base}/observations/HO-001/citations", json={"evidence": "EV-002", "locator": "row 4"}
    )
    assert cited.status_code == 201, cited.text
    verdict = m.post(
        f"{base}/observations/IP-001/verdicts",
        json={"verdict": "malicious", "citations": [{"evidence": "EV-002"}]},
    )
    assert verdict.status_code == 201, verdict.text
    create(api, incident, {"kind": "ip_address", "address": "10.9.9.9"})
    bad = m.post(
        f"{base}/relationships",
        json={"type": "communicates-with", "source": "HO-001", "target": "IP-002"},
    )
    assert bad.status_code == 201, bad.text
    review(api, incident, bad.json()["code"], "reject", user="j.okafor", reason="Wrong host")
    cite(api, incident, "FD-002", bad.json()["code"])
    proposed_relationship(api, incident, ip="10.7.7.7")
    agent_client(api, incident).post(
        f"{base}/observations/HO-001/verdicts",
        json={"verdict": "suspicious", "citations": [{"evidence": "EV-001"}]},
    )


def canonical(bundle: dict[str, Any]) -> list[str]:
    """Records with bundle ids replaced by what they say and Evidence named by hash alone."""
    records: list[dict[str, Any]] = bundle["records"]
    labels: dict[str, str] = {}
    for r in records:
        match r["type"]:
            case "observation":
                labels[r["id"]] = f"{r['data']['kind']}:{r['data'].get('name') or r['data']}"
            case "relationship":
                labels[r["id"]] = f"rel {r['relationship_type']} {r['source']} {r['target']}"
            case "event":
                labels[r["id"]] = f"evt {r['description']}"
            case "finding":
                labels[r["id"]] = f"fd {r['statement']}"
            case "verdict":
                labels[r["id"]] = f"vd {r['observation']} {r['verdict']}"
            case "clock_skew":
                labels[r["id"]] = f"skew {r['host']}"
            case "reference_link":
                labels[r["id"]] = f"link {r['link_type']} {r['source']} {r['reference']}"

    def swap(value: Any) -> Any:
        if isinstance(value, str):
            return labels.get(value, value)
        if isinstance(value, list):
            return [swap(v) for v in value]
        if isinstance(value, dict):
            hashed = bool(value.get("sha256"))
            return {
                k: swap(v)
                for k, v in value.items()
                if k != "id" and not (hashed and k in {"evidence", "target"})
            }
        return value

    first = {r["id"]: labels[r["id"]] for r in records}
    for r in records:
        r["id"] = first[r["id"]]
    return sorted(json.dumps(swap(r), sort_keys=True) for r in records)


def target_incident(api: Api, *, order_swapped: bool = True) -> str:
    target = make_incident(api)
    uploads = [(VPN, "vpn-auth.log", "VPN log"), (HELPDESK, "helpdesk.csv", "Helpdesk export")]
    for content, filename, title in reversed(uploads) if order_swapped else uploads:
        upload(api, target, content=content, filename=filename, title=title)
    return target


def test_a_full_export_reimports_with_nothing_lost_but_the_evidence_bytes(
    api: Api, incident: str
) -> None:
    full_incident(api, incident)
    source = exported(api, incident)
    kinds = {r["type"] for r in source["records"]}
    assert kinds == {
        "observation",
        "relationship",
        "event",
        "finding",
        "verdict",
        "clock_skew",
        "reference_link",
    }
    states = {r.get("review_state") for r in source["records"]}
    assert {"accepted", "proposed", "rejected"} <= states

    target = target_incident(api)
    response = api.as_("m.arden").post(
        f"/api/incidents/{target}/imports",
        content=json.dumps(source).encode(),
        headers={"content-type": "application/json"},
    )
    assert response.status_code == 201, response.text

    assert canonical(exported(api, target)) == canonical(source)
    skewed = api.as_("m.arden").get(f"/api/incidents/{target}/clock-skews").json()
    assert [(s["host"]["name"], s["offset_seconds"], s["evidence"]) for s in skewed] == [
        ("fs-fin-01", 192, ["EV-002"])
    ]


def test_evidence_is_found_by_hash_and_a_missing_hash_fails_that_record(
    api: Api, incident: str
) -> None:
    full_incident(api, incident)
    source = exported(api, incident)
    target = make_incident(api)
    upload(api, target, content=b"something else\n", filename="other.log", title="Other")

    response = api.as_("m.arden").post(
        f"/api/incidents/{target}/imports",
        content=json.dumps(source).encode(),
        headers={"content-type": "application/json"},
    )

    assert response.status_code == 422
    assert any("No Evidence in this Incident has sha256" in p for p in response.json()["detail"])


def test_rolling_back_the_reimport_removes_every_record_type(api: Api, incident: str) -> None:
    full_incident(api, incident)
    target = target_incident(api)
    response = api.as_("m.arden").post(
        f"/api/incidents/{target}/imports",
        content=json.dumps(exported(api, incident)).encode(),
        headers={"content-type": "application/json"},
    )
    code = response.json()["batch"]["code"]

    rolled = api.as_("j.okafor").post(
        f"/api/incidents/{target}/imports/{code}/rollback", json={"confirm": code}
    )

    assert rolled.status_code == 200, rolled.text
    assert exported(api, target)["records"] == []
    assert api.as_("m.arden").get(f"/api/incidents/{target}/clock-skews").json() == []
