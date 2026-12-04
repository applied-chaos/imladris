from typing import Any

import pytest
from evidence_support import upload
from observations_support import HOST, create
from reference_data_support import load
from review_support import agent_client
from support import Api


def _create_ta(
    api: Api, incident: str, name: str = "Unidentified Threat Actor", user: str = "m.arden"
) -> dict[str, Any]:
    return create(api, incident, {"kind": "threat_actor", "name": name}, user)


def test_importing_an_attack_bundle_loads_items_and_is_idempotent(api: Api, incident: str) -> None:
    first = load(api)
    assert first["counts"]["attack_pattern"] == 2
    assert first["counts"]["intrusion_set"] == 1
    assert first["counts"]["vulnerability"] == 1
    assert first["counts"]["relations"] == 1

    again = load(api)
    assert again["counts"] == {k: 0 for k in again["counts"]}

    listing = api.as_("m.arden").get("/api/reference-data", params={"kind": "attack_pattern"})
    body = listing.json()
    assert [i["external_id"] for i in body["items"]] == ["T1110.003", "T1567.002"]
    assert body["counts"] == {
        "threat_actor": 0,
        "intrusion_set": 1,
        "attack_pattern": 2,
        "vulnerability": 1,
    }
    assert body["last_sync"]["source"] == "bundle.json"
    assert body["items"][0]["attributes"]["tactics"] == ["credential-access"]


def test_the_deprecated_technique_and_other_object_types_are_left_out(
    api: Api, incident: str
) -> None:
    load(api)
    codes = api.as_("m.arden").get(
        "/api/reference-data", params={"kind": "attack_pattern", "q": "T1000"}
    )
    assert codes.json()["items"] == []


def test_a_bundle_that_is_not_stix_is_refused(api: Api, incident: str) -> None:
    response = api.as_("j.okafor").post(
        "/api/reference-data/import", files={"file": ("x.json", b'{"type": "report"}')}
    )
    assert response.status_code == 422


def test_only_leads_and_admins_change_reference_data(api: Api, incident: str) -> None:
    body = {
        "kind": "intrusion_set",
        "name": "Salt Orchard",
        "attributes": {"motivation": "Financial"},
    }
    assert api.as_("m.arden").post("/api/reference-data", json=body).status_code == 403
    assert api.as_("r.lindqvist").post("/api/reference-data", json=body).status_code == 403
    assert (
        api.as_("m.arden")
        .post("/api/reference-data/import", files={"file": ("b", b"{}")})
        .status_code
        == 403
    )
    created = api.as_("j.okafor").post("/api/reference-data", json=body)
    assert created.status_code == 201
    assert created.json()["code"] == "REF-IS-01"
    admin = api.as_("someone.admin", admin=True).post(
        "/api/reference-data", json={"kind": "threat_actor", "name": "Known Actor"}
    )
    assert admin.status_code == 201


def test_items_are_unique_by_natural_key_and_validated_by_kind(api: Api, incident: str) -> None:
    lead = api.as_("j.okafor")
    ok = lead.post(
        "/api/reference-data",
        json={"kind": "vulnerability", "name": "x", "external_id": "cve-2021-44228"},
    )
    assert ok.status_code == 201
    assert ok.json()["name"] == "CVE-2021-44228"
    assert (
        lead.post(
            "/api/reference-data",
            json={"kind": "vulnerability", "name": "x", "external_id": "CVE-2021-44228"},
        ).status_code
        == 409
    )
    assert (
        lead.post(
            "/api/reference-data",
            json={"kind": "vulnerability", "name": "x", "external_id": "nope"},
        ).status_code
        == 422
    )
    assert (
        lead.post("/api/reference-data", json={"kind": "attack_pattern", "name": "x"}).status_code
        == 422
    )
    assert (
        lead.post(
            "/api/reference-data",
            json={"kind": "intrusion_set", "name": "x", "attributes": {"tactics": ["a"]}},
        ).status_code
        == 422
    )


def test_editing_keeps_a_history(api: Api, incident: str) -> None:
    load(api)
    lead = api.as_("j.okafor")
    edited = lead.patch(
        "/api/reference-data/REF-IS-01",
        json={"attributes": {"aliases": ["HERON-7", "Spray Kitten"]}},
    )
    assert edited.status_code == 200
    detail = lead.get("/api/reference-data/REF-IS-01").json()
    assert detail["attributes"]["aliases"] == ["HERON-7", "Spray Kitten"]
    assert detail["attributes"]["motivation"] == "Financial"
    assert any("attributes" in h["text"] for h in detail["history"])
    assert [u["external_id"] for u in detail["uses"]] == ["T1110.003"]


def test_a_threat_actor_is_attributed_to_an_intrusion_set_with_citations(
    api: Api, incident: str
) -> None:
    load(api)
    ta = _create_ta(api, incident)
    ev = str(upload(api, incident)["code"])
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/reference-links",
        json={
            "type": "attributed-to",
            "source": ta["code"],
            "reference": "REF-IS-01",
            "confidence": 15,
            "citations": [{"evidence": ev, "locator": "lines 1-2"}],
        },
    )
    assert response.status_code == 201, response.text
    link = response.json()
    assert link["code"] == "RL-001"
    assert link["review_state"] == "accepted"
    assert link["confidence_label"] == "low"
    assert link["reference"]["name"] == "Grey Heron"
    assert link["citations"][0]["evidence"] == ev

    again = api.as_("m.arden").post(
        f"/api/incidents/{incident}/reference-links",
        json={"type": "attributed-to", "source": ta["code"], "reference": "REF-IS-01"},
    )
    assert again.status_code == 409


def test_link_rules_follow_the_kinds(api: Api, incident: str) -> None:
    load(api)
    host = create(api, incident, HOST)
    ta = _create_ta(api, incident)
    post = api.as_("m.arden").post
    path = f"/api/incidents/{incident}/reference-links"
    assert (
        post(
            path, json={"type": "attributed-to", "source": host["code"], "reference": "REF-IS-01"}
        ).status_code
        == 422
    )
    assert (
        post(
            path, json={"type": "attributed-to", "source": ta["code"], "reference": "T1110.003"}
        ).status_code
        == 422
    )
    assert (
        post(
            path, json={"type": "uses", "source": host["code"], "reference": "T1110.003"}
        ).status_code
        == 422
    )
    assert (
        post(
            path, json={"type": "uses", "source": ta["code"], "reference": "T1110.003"}
        ).status_code
        == 201
    )
    assert (
        post(
            path, json={"type": "uses", "source": ta["code"], "reference": "REF-IS-01"}
        ).status_code
        == 422
    )
    assert (
        post(path, json={"type": "uses", "source": "TA-099", "reference": "T1110.003"}).status_code
        == 422
    )
    assert (
        api.as_("r.lindqvist")
        .post(path, json={"type": "uses", "source": ta["code"], "reference": "T1567.002"})
        .status_code
        == 403
    )


def test_findings_can_use_attack_patterns(api: Api, incident: str) -> None:
    load(api)
    finding = api.as_("m.arden").post(
        f"/api/incidents/{incident}/findings", json={"statement": "Passwords were sprayed"}
    )
    code = finding.json()["code"]
    link = api.as_("m.arden").post(
        f"/api/incidents/{incident}/reference-links",
        json={"type": "uses", "source": code, "reference": "T1110.003"},
    )
    assert link.status_code == 201, link.text
    assert link.json()["source_type"] == "finding"
    listed = api.as_("r.lindqvist").get(
        f"/api/incidents/{incident}/reference-links", params={"source": code}
    )
    assert [x["reference"]["external_id"] for x in listed.json()] == ["T1110.003"]


def test_agent_links_start_proposed_and_are_reviewable(api: Api, incident: str) -> None:
    load(api)
    ta = _create_ta(api, incident)
    ev = upload(api, incident)["code"]
    link = agent_client(api, incident).post(
        f"/api/incidents/{incident}/reference-links",
        json={
            "type": "attributed-to",
            "source": ta["code"],
            "reference": "REF-IS-01",
            "citations": [{"evidence": ev}],
        },
    )
    assert link.status_code == 201, link.text
    assert link.json()["review_state"] == "proposed"
    accepted = api.as_("j.okafor").post(f"/api/incidents/{incident}/review/RL-001/accept", json={})
    assert accepted.status_code == 200, accepted.text
    shown = api.as_("m.arden").get(f"/api/incidents/{incident}/reference-links").json()
    assert shown[0]["review_state"] == "accepted"


def test_linked_incidents_are_listed_only_when_the_caller_can_open_them(
    api: Api, incident: str
) -> None:
    load(api)
    ta = _create_ta(api, incident)
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/reference-links",
        json={"type": "attributed-to", "source": ta["code"], "reference": "REF-IS-01"},
    )
    other = (
        api.as_("j.okafor")
        .post("/api/incidents", json={"title": "Second", "members": []})
        .json()["code"]
    )
    ta2 = _create_ta(api, other, user="j.okafor")
    api.as_("j.okafor").post(
        f"/api/incidents/{other}/reference-links",
        json={"type": "attributed-to", "source": ta2["code"], "reference": "REF-IS-01"},
    )

    mine = api.as_("m.arden").get("/api/reference-data/REF-IS-01").json()
    assert [x["incident"] for x in mine["linked_in"]] == [incident]
    assert mine["hidden_incidents"] == 1
    assert mine["incidents"] == 1

    both = api.as_("j.okafor").get("/api/reference-data/REF-IS-01").json()
    assert {x["incident"] for x in both["linked_in"]} == {incident, other}
    assert both["hidden_incidents"] == 0


def test_deleting_a_link_keeps_it_in_the_audit_log(api: Api, incident: str) -> None:
    load(api)
    ta = _create_ta(api, incident)
    link = (
        api.as_("m.arden")
        .post(
            f"/api/incidents/{incident}/reference-links",
            json={"type": "attributed-to", "source": ta["code"], "reference": "REF-IS-01"},
        )
        .json()
    )
    assert (
        api.as_("m.arden")
        .delete(f"/api/incidents/{incident}/reference-links/{link['code']}")
        .status_code
        == 204
    )
    assert api.as_("m.arden").get(f"/api/incidents/{incident}/reference-links").json() == []
    audit = api.as_("m.arden").get(f"/api/incidents/{incident}/audit").json()
    assert any(e["entity_type"] == "reference_link" and e["action"] == "delete" for e in audit)


@pytest.mark.parametrize("path", ["/api/reference-data", "/api/reference-data/REF-IS-01"])
def test_reference_data_needs_sign_in(api: Api, path: str) -> None:
    api.client.headers.pop("Authorization", None)
    assert api.client.get(path).status_code == 401


def test_an_analyst_proposes_and_a_lead_accepts_or_rejects(api: Api, incident: str) -> None:
    load(api)
    body = {
        "kind": "intrusion_set",
        "name": "Salt Orchard",
        "attributes": {"motivation": "Financial"},
    }
    proposed = api.as_("m.arden").post(
        "/api/reference-data/proposals", json={"action": "create", "create": body}
    )
    assert proposed.status_code == 201, proposed.text
    proposal = proposed.json()
    assert (proposal["state"], proposal["name"], proposal["proposed_by"]) == (
        "proposed",
        "Salt Orchard",
        "m.arden",
    )
    listing = api.as_("m.arden").get("/api/reference-data", params={"kind": "intrusion_set"}).json()
    assert [i["name"] for i in listing["items"]] == ["Grey Heron"]
    assert (listing["can_edit"], listing["can_propose"]) == (False, True)

    edit = api.as_("m.arden").post(
        "/api/reference-data/proposals",
        json={"action": "edit", "reference": "REF-IS-01", "edit": {"description": "Sprays VPNs"}},
    )
    assert edit.status_code == 201

    mine = api.as_("m.arden").get("/api/reference-data/proposals").json()
    assert len(mine) == 2
    assert api.as_("r.lindqvist").get("/api/reference-data/proposals").json() == []
    assert (
        api.as_("m.arden")
        .post(f"/api/reference-data/proposals/{proposal['id']}/accept")
        .status_code
        == 403
    )

    lead = api.as_("j.okafor")
    assert lead.post(f"/api/reference-data/proposals/{proposal['id']}/accept").status_code == 200
    names = [
        i["name"]
        for i in lead.get("/api/reference-data", params={"kind": "intrusion_set"}).json()["items"]
    ]
    assert names == ["Grey Heron", "Salt Orchard"]
    rejected = lead.post(
        f"/api/reference-data/proposals/{edit.json()['id']}/reject", json={"reason": "Unsourced"}
    )
    assert rejected.status_code == 200
    assert rejected.json()["reason"] == "Unsourced"
    assert (
        lead.post(
            f"/api/reference-data/proposals/{proposal['id']}/reject", json={"reason": "x"}
        ).status_code
        == 409
    )
    assert lead.get("/api/reference-data/REF-IS-01").json()["description"] == ""
    pending = lead.get("/api/reference-data/proposals", params={"state": "proposed"}).json()
    assert pending == []


def test_leads_do_not_propose_and_viewers_cannot(api: Api, incident: str) -> None:
    body = {"action": "create", "create": {"kind": "threat_actor", "name": "X"}}
    assert api.as_("j.okafor").post("/api/reference-data/proposals", json=body).status_code == 409
    assert (
        api.as_("r.lindqvist").post("/api/reference-data/proposals", json=body).status_code == 403
    )
    bad = api.as_("m.arden").post("/api/reference-data/proposals", json={"action": "edit"})
    assert bad.status_code == 422
