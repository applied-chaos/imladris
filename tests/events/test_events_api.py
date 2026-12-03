from agents_support import as_agent, issue_token
from events_support import event, evidence, host, skew
from observations_support import create
from reference_data_support import load_patterns
from support import Api


def test_event_keeps_honest_time_precision_original_and_zone(api: Api, incident: str) -> None:
    ev = event(
        api,
        incident,
        time="2026-11-28T04:25:48+02:00",
        end_time="2026-11-28T03:52:00Z",
        precision="minute",
        original_timestamp="28/11/2026 04:25:48 EET",
        source_zone="Europe/Helsinki",
        kind="authentication",
    )
    assert ev["code"] == "EVT-002"
    assert ev["time"].startswith("2026-11-28T02:25:48")
    assert ev["end_time"].startswith("2026-11-28T03:52:00")
    assert (ev["precision"], ev["source_zone"]) == ("minute", "Europe/Helsinki")
    assert ev["original_timestamp"] == "28/11/2026 04:25:48 EET"
    assert ev["recorded_at"]
    assert ev["review_state"] == "accepted"
    assert ev["author"] == "m.arden"


def test_event_validation(api: Api, incident: str) -> None:
    event(api, incident, time="2026-11-28T02:25:48", expect=422)
    event(api, incident, end_time="2026-11-28T01:00:00Z", expect=422)
    event(api, incident, source_zone="Mars/Olympus", expect=422)
    event(api, incident, observations=["HO-009"], expect=422)
    event(api, incident, user="r.lindqvist", expect=403)


def test_agent_events_start_proposed(api: Api, incident: str) -> None:
    agent = as_agent(api, issue_token(api, incident)["token"])
    payload = {"description": "svc_backup authenticates over SMB", "time": "2026-11-28T02:25:48Z"}
    made = agent.post(f"/api/incidents/{incident}/events", json=payload)
    assert made.status_code == 201, made.text
    assert made.json()["review_state"] == "proposed"


def test_agent_event_is_reviewed_in_the_queue_and_leaves_the_event_page(
    api: Api, incident: str
) -> None:
    ev = evidence(api, incident)
    agent = as_agent(api, issue_token(api, incident)["token"])
    payload = {
        "description": "Scheduled task created",
        "time": "2026-11-28T02:25:48Z",
        "citations": [{"evidence": ev}],
    }
    assert agent.post(f"/api/incidents/{incident}/events", json=payload).status_code == 201

    [item] = api.as_("m.arden").get(f"/api/incidents/{incident}/review?kind=event").json()["items"]
    assert (item["code"], item["support"], item["counted_links"]) == ("EVT-002", "supported", 1)
    path = f"/api/incidents/{incident}/events/EVT-002"
    rejected = api.as_("m.arden").post(
        f"/api/incidents/{incident}/review/EVT-002/reject", json={"reason": "Not ours"}
    )
    assert rejected.status_code == 200
    assert api.as_("m.arden").get(path).json()["review_state"] == "rejected"
    assert api.as_("m.arden").patch(path, json={"review_state": "accepted"}).status_code == 200
    assert api.as_("m.arden").get(path).json()["review_state"] == "rejected"


def test_links_citations_and_uncited_flag(api: Api, incident: str) -> None:
    ho = host(api, incident)
    create(api, incident, {"kind": "threat_actor", "name": "Unidentified Threat Actor"})
    load_patterns(api, "T1021.001")
    ev = evidence(api, incident)
    cited = event(
        api,
        incident,
        observations=[ho],
        threat_actors=["TA-001"],
        attack_patterns=["T1021.001"],
        citations=[{"evidence": ev, "locator": "line 2", "excerpt": "ACCEPT"}],
    )
    assert [h["code"] for h in cited["hosts"]] == [ho]
    assert (cited["threat_actors"], cited["attack_patterns"]) == (["TA-001"], ["T1021.001"])
    assert cited["citation_count"] == 1
    assert cited["uncited"] is False
    assert cited["citations"][0]["excerpt"] == "ACCEPT"
    assert event(api, incident)["uncited"] is True

    event(api, incident, expect=201)
    bad = api.as_("m.arden").post(
        f"/api/incidents/{incident}/events/EVT-003/citations", json={"evidence": "EV-099"}
    )
    assert bad.status_code == 422

    base = f"/api/incidents/{incident}/events/EVT-002"
    edited = api.as_("m.arden").patch(base, json={"observations": [], "attack_patterns": []})
    assert edited.json()["hosts"] == []
    assert edited.json()["attack_patterns"] == []
    cid = edited.json()["citations"][0]["id"]
    assert api.as_("m.arden").delete(f"{base}/citations/{cid}").status_code == 204
    assert api.as_("m.arden").get(base).json()["uncited"] is True
    assert api.as_("m.arden").delete(base).status_code == 204
    assert api.as_("m.arden").get(base).status_code == 404


def test_restricted_evidence_shows_only_code_and_hash_to_others(api: Api, incident: str) -> None:
    api.sign_in("k.mensah")
    ev = evidence(api, incident, restricted_to="m.arden")
    ok = event(api, incident, citations=[{"evidence": ev, "excerpt": "secret", "locator": "l1"}])
    assert ok["citations"][0]["excerpt"] == "secret"
    seen = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/events/EVT-002").json()
    [c] = seen["citations"]
    assert c["restricted"] is True
    assert (c["excerpt"], c["locator"], c["evidence_title"]) == ("", "", "")
    assert c["evidence"] == ev
    assert len(c["sha256"]) == 64
    assert seen["citation_count"] == 1


def test_clock_skew_needs_evidence_and_shifts_the_event_time(api: Api, incident: str) -> None:
    ho = host(api, incident)
    ev = evidence(api, incident)
    url = f"/api/incidents/{incident}/hosts/{ho}/clock-skew"
    no_evidence = api.as_("m.arden").put(url, json={"offset_seconds": 192, "citations": []})
    assert no_evidence.status_code == 422
    assert api.as_("m.arden").get(url).status_code == 404

    out = skew(api, incident, ho, 192, ev)
    assert (out["label"], out["evidence"], out["host"]["code"]) == ("+3m12s", [ev], ho)

    shifted = event(api, incident, observations=[ho], time="2026-11-28T02:25:48Z")
    assert shifted["time"].startswith("2026-11-28T02:29:00")
    assert shifted["recorded_time"].startswith("2026-11-28T02:25:48")
    assert shifted["skew"]["offset_seconds"] == 192

    skew(api, incident, ho, -60, ev)
    again = api.as_("m.arden").get(f"/api/incidents/{incident}/events/EVT-002").json()
    assert again["time"].startswith("2026-11-28T02:24:48")
    assert [
        s["offset_seconds"]
        for s in api.as_("m.arden").get(f"/api/incidents/{incident}/clock-skews").json()
    ] == [-60]
    assert api.as_("m.arden").delete(url).status_code == 204
    assert api.as_("m.arden").get(url).status_code == 404


def test_clock_skew_only_on_hosts(api: Api, incident: str) -> None:
    from observations_support import create

    ip = create(api, incident, {"kind": "ip_address", "address": "10.0.0.1"})["code"]
    ev = evidence(api, incident)
    response = api.as_("m.arden").put(
        f"/api/incidents/{incident}/hosts/{ip}/clock-skew",
        json={"offset_seconds": 5, "citations": [{"evidence": ev}]},
    )
    assert response.status_code == 422


def test_audit_log_hides_restricted_excerpts_from_others(api: Api, incident: str) -> None:
    api.sign_in("k.mensah")
    ev = evidence(api, incident, restricted_to="m.arden")
    event(api, incident, citations=[{"evidence": ev, "excerpt": "AUDIT-SECRET"}])
    url = f"/api/incidents/{incident}/audit"
    assert "AUDIT-SECRET" in api.as_("m.arden").get(url).text
    assert "AUDIT-SECRET" not in api.as_("j.okafor").get(url).text
    assert "AUDIT-SECRET" not in api.as_("r.lindqvist").get(url).text


def test_threat_actors_and_attack_patterns_are_real_references(api: Api, incident: str) -> None:
    ho = host(api, incident)
    create(api, incident, {"kind": "threat_actor", "name": "Unidentified Threat Actor"})
    load_patterns(api, "T1021.001")
    base = f"/api/incidents/{incident}"
    unknown = api.as_("m.arden").post(
        f"{base}/events",
        json={
            "description": "x",
            "time": "2026-11-28T02:25:48Z",
            "attack_patterns": ["T9999"],
        },
    )
    assert unknown.status_code == 422
    not_actor = api.as_("m.arden").post(
        f"{base}/events",
        json={"description": "x", "time": "2026-11-28T02:25:48Z", "threat_actors": [ho]},
    )
    assert not_actor.status_code == 422

    made = event(
        api, incident, observations=[ho], threat_actors=["TA-001"], attack_patterns=["T1021.001"]
    )
    assert made["threat_actors"] == ["TA-001"]
    links = (
        api.as_("m.arden").get(f"{base}/reference-links", params={"source": made["code"]}).json()
    )
    assert [(x["type"], x["reference"]["external_id"], x["source_type"]) for x in links] == [
        ("uses", "T1021.001", "event")
    ]
    ta_links = api.as_("m.arden").get(f"{base}/observations/TA-001/merges")
    assert ta_links.status_code == 200
    assert api.as_("m.arden").delete(f"{base}/events/{made['code']}").status_code == 204
    assert api.as_("m.arden").get(f"{base}/reference-links").json() == []
