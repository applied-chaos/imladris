from agents_support import as_agent, issue_token
from findings_support import finding, get, relationship
from review_support import agent_client, evidence, proposed_relationship, queue, review
from support import Api


def test_agent_claims_start_proposed_and_human_claims_accepted(api: Api, incident: str) -> None:
    agent = agent_client(api, incident)
    by_agent = agent.post(f"/api/incidents/{incident}/findings", json={"statement": "Spray"}).json()
    by_human = finding(api, incident, "Human finding")
    rl = proposed_relationship(api, incident)

    assert (by_agent["review_state"], by_agent["created_by"]) == ("proposed", "agent:triage-bot")
    assert by_agent["author_kind"] == "agent"
    assert (by_human["review_state"], by_human["author_kind"]) == ("accepted", "human")
    listed = api.as_("m.arden").get(f"/api/incidents/{incident}/relationships/{rl}").json()
    assert listed["review_state"] == "proposed"
    q = queue(api, incident)
    assert [i["code"] for i in q["items"]] == [rl, by_agent["code"]]
    assert q["counts"] == {
        "all": 2,
        "finding": 1,
        "relationship": 1,
        "event": 0,
        "verdict": 0,
        "reference_link": 0,
        "observation": 0,
        "clock_skew": 0,
    }
    assert q["agents"] == [{"name": "agent:triage-bot", "count": 2}]


def test_claim_detail_names_who_issued_the_agents_token(api: Api, incident: str) -> None:
    rl = proposed_relationship(api, incident)
    mine = finding(api, incident, "Mine")

    shown = api.as_("m.arden").get(f"/api/incidents/{incident}/review/{rl}").json()
    assert shown["author_issuer"] == "j.okafor"
    own = api.as_("m.arden").get(f"/api/incidents/{incident}/review/{mine['code']}").json()
    assert own["author_issuer"] is None


def test_queue_filters_by_kind_and_agent(api: Api, incident: str) -> None:
    rl = proposed_relationship(api, incident)

    assert [i["code"] for i in queue(api, incident, kind="relationship")["items"]] == [rl]
    assert queue(api, incident, kind="finding")["items"] == []
    assert queue(api, incident, agent="agent:other")["items"] == []
    assert len(queue(api, incident, agent="agent:triage-bot")["items"]) == 1


def test_analyst_accepts_and_the_claim_changes_state(api: Api, incident: str) -> None:
    rl = proposed_relationship(api, incident, cites=evidence(api, incident))

    done = review(api, incident, rl, "accept")

    assert done["review_state"] == "accepted"
    assert queue(api, incident)["items"] == []
    shown = api.as_("m.arden").get(f"/api/incidents/{incident}/relationships/{rl}").json()
    assert shown["review_state"] == "accepted"
    assert review(api, incident, rl, "accept")["review_state"] == "accepted"
    audit = api.as_("j.okafor").get(f"/api/incidents/{incident}/audit").json()
    assert any(e["entity_type"] == "claim_review" and e["author"] == "m.arden" for e in audit)


def test_agents_and_viewers_cannot_review(api: Api, incident: str) -> None:
    rl = proposed_relationship(api, incident)
    url = f"/api/incidents/{incident}/review/{rl}/accept"

    assert as_agent(api, issue_token(api, incident)["token"]).post(url, json={}).status_code == 403
    assert api.as_("r.lindqvist").post(url, json={}).status_code == 403
    assert queue(api, incident, user="r.lindqvist")["counts"]["all"] == 1
    assert queue(api, incident)["counts"]["all"] == 1


def test_rejecting_needs_a_reason_and_records_who(api: Api, incident: str) -> None:
    rl = proposed_relationship(api, incident)
    url = f"/api/incidents/{incident}/review/{rl}/reject"

    assert api.as_("m.arden").post(url, json={}).status_code == 422
    assert api.as_("m.arden").post(url, json={"reason": "  "}).status_code == 422
    done = review(api, incident, rl, "reject", reason="Not the same host")

    assert done["review_state"] == "rejected"
    assert (done["reviewed_by"], done["reason"]) == ("m.arden", "Not the same host")
    assert queue(api, incident)["items"] == []


def test_rejecting_flags_every_finding_that_relies_on_the_claim(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    rl = relationship(api, incident, cites=ev)
    base = finding(api, incident, "Base", citations=[{"target": rl}])
    top = finding(api, incident, "Top", citations=[{"target": base["code"]}])
    other = finding(api, incident, "Unrelated", citations=[{"target": ev}])

    detail = api.as_("m.arden").get(f"/api/incidents/{incident}/review/{rl}").json()
    assert [r["code"] for r in detail["relied_on_by"]] == [base["code"], top["code"]]

    review(api, incident, rl, "reject", user="j.okafor", reason="Wrong host")

    for fd in (base, top):
        shown = get(api, incident, fd["code"])
        assert shown["supported"] is False
        assert "rejected" in shown["problems"]
        assert f"{rl} rejected by j.okafor" in shown["why"]
    assert get(api, incident, other["code"])["supported"] is True


def test_proposed_link_is_not_counted_until_accepted(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    rl = proposed_relationship(api, incident, cites=ev)
    fd = finding(api, incident, "Relies on proposal", citations=[{"target": rl}])

    assert fd["supported"] is False
    assert "proposed" in fd["problems"]
    link = next(c for c in fd["citations"] if c["target"] == rl)
    assert (link["review_state"], link["author"], link["author_kind"]) == (
        "proposed",
        "agent:triage-bot",
        "agent",
    )

    review(api, incident, rl, "accept")

    assert get(api, incident, fd["code"])["supported"] is True


def test_a_proposed_claim_is_judged_on_its_own_chain(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    agent = agent_client(api, incident)
    body = {"statement": "Spray", "citations": [{"target": ev}]}
    made = agent.post(f"/api/incidents/{incident}/findings", json=body).json()

    assert made["supported"] is True
    [item] = queue(api, incident)["items"]
    assert (item["support"], item["counted_links"]) == ("supported", 1)


def test_a_lead_can_reject_a_human_finding_and_reverse_it(api: Api, incident: str) -> None:
    fd = finding(api, incident, "Mistaken", citations=[{"target": evidence(api, incident)}])

    rejected = review(api, incident, fd["code"], "reject", reason="Wrong")
    assert get(api, incident, fd["code"])["review_state"] == "rejected"
    assert rejected["review_state"] == "rejected"
    restored = review(api, incident, fd["code"], "accept")
    assert restored["review_state"] == "accepted"


def test_bulk_accept_refuses_unsupported_claims(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    good = proposed_relationship(api, incident, cites=ev)
    bad = proposed_relationship(api, incident, ip="10.8.8.8")
    url = f"/api/incidents/{incident}/review/accept"

    refused = api.as_("m.arden").post(url, json={"codes": [good, bad]})
    assert refused.status_code == 409
    assert bad in refused.json()["detail"]
    assert queue(api, incident)["counts"]["all"] == 2

    ok = api.as_("m.arden").post(url, json={"codes": [good]})
    assert ok.status_code == 200
    assert [i["review_state"] for i in ok.json()] == ["accepted"]
    assert [i["code"] for i in queue(api, incident)["items"]] == [bad]


def test_single_accept_refuses_an_unsupported_claim_like_bulk_accept(
    api: Api, incident: str
) -> None:
    bad = proposed_relationship(api, incident)

    refused = api.as_("m.arden").post(f"/api/incidents/{incident}/review/{bad}/accept", json={})

    assert refused.status_code == 409
    assert bad in refused.json()["detail"]
    assert [i["code"] for i in queue(api, incident)["items"]] == [bad]


def test_unknown_claim_code_is_404(api: Api, incident: str) -> None:
    r = api.as_("m.arden").post(f"/api/incidents/{incident}/review/RL-999/accept", json={})
    assert r.status_code == 404
    r = api.as_("m.arden").post(f"/api/incidents/{incident}/review/XX-1/accept", json={})
    assert r.status_code == 404


def test_graph_draws_proposed_edges_and_can_hide_them(api: Api, incident: str) -> None:
    rl = proposed_relationship(api, incident, cites=evidence(api, incident))
    graph = f"/api/incidents/{incident}/graph?root=HO-001"

    [edge] = api.as_("m.arden").get(graph).json()["edges"]
    assert (edge["code"], edge["review_state"], edge["author_kind"]) == (rl, "proposed", "agent")
    hidden = api.as_("m.arden").get(graph + "&review_state=accepted").json()
    assert hidden["edges"] == []

    review(api, incident, rl, "accept")
    [accepted] = api.as_("m.arden").get(graph + "&review_state=accepted").json()["edges"]
    assert accepted["review_state"] == "accepted"
    review(api, incident, rl, "reject", reason="Wrong")
    assert api.as_("m.arden").get(graph).json()["edges"] == []


def test_merge_preview_names_proposed_claims_that_would_move(api: Api, incident: str) -> None:
    rl = proposed_relationship(api, incident)
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations",
        json={"kind": "ip_address", "address": "10.9.9.10"},
    )

    preview = api.as_("m.arden").get(
        f"/api/incidents/{incident}/observations/IP-001/merge-preview?into=IP-002"
    )
    assert preview.status_code == 200, preview.text
    assert preview.json()["proposed"] == [
        {"code": rl, "author": "agent:triage-bot", "author_kind": "agent"}
    ]


def test_merge_preview_names_proposed_events_that_would_move(api: Api, incident: str) -> None:
    proposed_relationship(api, incident)
    agent = agent_client(api, incident)
    made = agent.post(
        f"/api/incidents/{incident}/events",
        json={"description": "Beacon", "time": "2026-11-28T02:40:00Z", "observations": ["IP-001"]},
    )
    assert made.status_code == 201, made.text
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations",
        json={"kind": "ip_address", "address": "10.9.9.10"},
    )

    preview = (
        api.as_("m.arden")
        .get(f"/api/incidents/{incident}/observations/IP-001/merge-preview?into=IP-002")
        .json()
    )
    assert {p["code"] for p in preview["proposed"]} == {"RL-001", "EVT-002"}
