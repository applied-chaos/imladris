from typing import Any

from evidence_support import upload
from merge_support import merge
from observations_support import HOST, create, evidence
from review_support import agent_client
from support import Api


def add(
    api: Api,
    incident: str,
    obs: str,
    body: dict[str, Any],
    user: str = "m.arden",
) -> Any:
    return api.as_(user).post(f"/api/incidents/{incident}/observations/{obs}/verdicts", json=body)


def _file(api: Api, incident: str) -> str:
    create(api, incident, HOST)
    fi = create(
        api, incident, {"kind": "file", "name": "rclone.exe", "sha256": "5e" * 32, "host": "HO-001"}
    )
    return str(fi["code"])


def test_a_verdict_is_a_claim_with_author_review_state_confidence_and_citations(
    api: Api, incident: str
) -> None:
    fi = _file(api, incident)
    ev = evidence(api, incident)
    response = add(
        api,
        incident,
        fi,
        {
            "verdict": "malicious",
            "confidence": 85,
            "citations": [{"evidence": ev, "locator": "sha256 5e2b9c"}],
        },
    )
    assert response.status_code == 201, response.text
    body = response.json()
    assert body["code"] == "VD-001"
    assert body["observation"] == fi
    assert body["verdict"] == "malicious"
    assert body["confidence_label"] == "high"
    assert body["review_state"] == "accepted"
    assert body["created_by"] == "m.arden"
    assert body["created_by_agent"] is False
    assert body["citations"][0]["evidence"] == ev


def test_a_verdict_needs_a_supporting_citation(api: Api, incident: str) -> None:
    fi = _file(api, incident)
    ev = evidence(api, incident)
    assert add(api, incident, fi, {"verdict": "benign", "citations": []}).status_code == 422
    refuting = add(
        api,
        incident,
        fi,
        {"verdict": "benign", "citations": [{"evidence": ev, "stance": "refutes"}]},
    )
    assert refuting.status_code == 422
    elsewhere = add(api, incident, fi, {"verdict": "benign", "citations": [{"evidence": "EV-099"}]})
    assert elsewhere.status_code == 422


def test_any_observation_kind_can_carry_a_verdict_and_values_are_checked(
    api: Api, incident: str
) -> None:
    create(api, incident, {"kind": "ip_address", "address": "185.220.101.47"})
    ev = evidence(api, incident)
    cite = [{"evidence": ev}]
    assert (
        add(api, incident, "IP-001", {"verdict": "suspicious", "citations": cite}).status_code
        == 201
    )
    assert add(api, incident, "IP-001", {"verdict": "evil", "citations": cite}).status_code == 422
    assert (
        add(api, incident, "IP-099", {"verdict": "unknown", "citations": cite}).status_code == 404
    )
    viewer = add(api, incident, "IP-001", {"verdict": "unknown", "citations": cite}, "r.lindqvist")
    assert viewer.status_code == 403


def test_an_agent_verdict_starts_proposed_and_a_lead_can_accept_it(api: Api, incident: str) -> None:
    fi = _file(api, incident)
    ev = evidence(api, incident)
    client = agent_client(api, incident)
    response = client.post(
        f"/api/incidents/{incident}/observations/{fi}/verdicts",
        json={"verdict": "malicious", "citations": [{"evidence": ev}]},
    )
    assert response.status_code == 201, response.text
    assert response.json()["review_state"] == "proposed"
    assert response.json()["created_by_agent"] is True
    listed = api.as_("m.arden").get(
        f"/api/incidents/{incident}/verdicts", params={"review_state": "proposed"}
    )
    assert [v["code"] for v in listed.json()] == ["VD-001"]
    queue = api.as_("m.arden").get(f"/api/incidents/{incident}/review").json()
    [item] = queue["items"]
    assert (item["code"], item["kind"], item["support"]) == ("VD-001", "verdict", "supported")
    done = api.as_("j.okafor").post(f"/api/incidents/{incident}/review/VD-001/accept", json={})
    assert done.status_code == 200, done.text
    after = api.as_("m.arden").get(f"/api/incidents/{incident}/verdicts/VD-001").json()
    assert after["review_state"] == "accepted"


def test_a_proposed_verdict_is_listed_when_merging(api: Api, incident: str) -> None:
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.11"})
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.12"})
    ev = evidence(api, incident)
    agent_client(api, incident).post(
        f"/api/incidents/{incident}/observations/IP-002/verdicts",
        json={"verdict": "suspicious", "citations": [{"evidence": ev}]},
    )
    preview = (
        api.as_("m.arden")
        .get(
            f"/api/incidents/{incident}/observations/IP-002/merge-preview",
            params={"into": "IP-001"},
        )
        .json()
    )
    assert [p["code"] for p in preview["proposed"]] == ["VD-001"]


def test_listing_filters_by_observation_and_value(api: Api, incident: str) -> None:
    fi = _file(api, incident)
    ev = evidence(api, incident)
    cite = [{"evidence": ev}]
    add(api, incident, fi, {"verdict": "malicious", "citations": cite})
    add(api, incident, "HO-001", {"verdict": "benign", "citations": cite})
    get = api.as_("r.lindqvist").get
    base = f"/api/incidents/{incident}/verdicts"
    assert [v["code"] for v in get(base).json()] == ["VD-001", "VD-002"]
    assert [v["code"] for v in get(base, params={"observation": "HO-001"}).json()] == ["VD-002"]
    assert [v["code"] for v in get(base, params={"verdict": "malicious"}).json()] == ["VD-001"]
    assert get(f"{base}/VD-002").json()["observation"] == "HO-001"


def test_citations_can_be_added_but_the_last_supporting_one_stays(api: Api, incident: str) -> None:
    fi = _file(api, incident)
    first = evidence(api, incident)
    second = evidence(api, incident, b"other\n")
    v = add(api, incident, fi, {"verdict": "malicious", "citations": [{"evidence": first}]}).json()
    path = f"/api/incidents/{incident}/verdicts/{v['code']}/citations"
    extra = api.as_("m.arden").post(path, json={"evidence": second, "stance": "refutes"})
    assert extra.status_code == 201
    only = v["citations"][0]["id"]
    assert api.as_("m.arden").delete(f"{path}/{only}").status_code == 409
    assert api.as_("m.arden").delete(f"{path}/{extra.json()['id']}").status_code == 204


def test_withdrawing_a_verdict_keeps_the_audit_trail(api: Api, incident: str) -> None:
    fi = _file(api, incident)
    ev = evidence(api, incident)
    add(api, incident, fi, {"verdict": "malicious", "citations": [{"evidence": ev}]})
    base = f"/api/incidents/{incident}"
    assert api.as_("m.arden").delete(f"{base}/verdicts/VD-001").status_code == 204
    assert api.as_("m.arden").get(f"{base}/verdicts").json() == []
    audit = api.as_("m.arden").get(f"{base}/audit").json()
    assert any(e["entity_type"] == "verdict" and e["action"] == "delete" for e in audit)


def test_restricted_evidence_cited_by_a_verdict_is_hidden_from_those_not_named(
    api: Api, incident: str
) -> None:
    fi = _file(api, incident)
    upload(api, incident, user="m.arden", restricted_to="m.arden")
    add(
        api,
        incident,
        fi,
        {
            "verdict": "malicious",
            "citations": [{"evidence": "EV-001", "locator": "secret", "excerpt": "x"}],
        },
    )
    named = api.as_("m.arden").get(f"/api/incidents/{incident}/verdicts/VD-001").json()
    other = api.as_("j.okafor").get(f"/api/incidents/{incident}/verdicts/VD-001").json()
    assert named["citations"][0]["locator"] == "secret"
    assert other["citations"][0]["restricted"] is True
    assert other["citations"][0]["locator"] == ""
    assert other["citations"][0]["evidence_title"] == ""
    assert other["citations"][0]["evidence"] == "EV-001"


def test_merge_moves_verdicts_to_the_survivor_and_unmerge_returns_them(
    api: Api, incident: str
) -> None:
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.11"})
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.12"})
    ev = evidence(api, incident)
    add(api, incident, "IP-002", {"verdict": "suspicious", "citations": [{"evidence": ev}]})
    base = f"/api/incidents/{incident}"
    preview = (
        api.as_("m.arden")
        .get(f"{base}/observations/IP-002/merge-preview", params={"into": "IP-001"})
        .json()
    )
    assert {m["name"]: m["count"] for m in preview["moves"]}["verdicts"] == 1
    done = merge(api, incident, "IP-002", "IP-001", resolutions={"address": "survivor"})
    assert done.status_code == 201, done.text
    moved = api.as_("m.arden").get(f"{base}/verdicts", params={"observation": "IP-001"}).json()
    assert [v["code"] for v in moved] == ["VD-001"]
    api.as_("m.arden").post(f"{base}/merges/{done.json()['id']}/reverse")
    back = api.as_("m.arden").get(f"{base}/verdicts", params={"observation": "IP-002"}).json()
    assert [v["code"] for v in back] == ["VD-001"]


def test_merging_threat_actors_moves_their_attributions(api: Api, incident: str) -> None:
    from reference_data_support import load

    load(api)
    create(api, incident, {"kind": "threat_actor", "name": "Actor A"})
    create(api, incident, {"kind": "threat_actor", "name": "Actor A (alt)"})
    evidence(api, incident)
    base = f"/api/incidents/{incident}"
    link = api.as_("m.arden").post(
        f"{base}/reference-links",
        json={"type": "attributed-to", "source": "TA-002", "reference": "REF-IS-01"},
    )
    assert link.status_code == 201
    done = merge(api, incident, "TA-002", "TA-001", resolutions={"name": "survivor"})
    assert done.status_code == 201, done.text
    moved = api.as_("m.arden").get(f"{base}/reference-links", params={"source": "TA-001"}).json()
    assert [x["code"] for x in moved] == ["RL-001"]
    api.as_("m.arden").post(f"{base}/merges/{done.json()['id']}/reverse")
    back = api.as_("m.arden").get(f"{base}/reference-links", params={"source": "TA-002"}).json()
    assert [x["code"] for x in back] == ["RL-001"]
