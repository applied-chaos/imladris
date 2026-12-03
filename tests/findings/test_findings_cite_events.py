from typing import Any

from events_support import event
from findings_support import cite, evidence, finding, get
from review_support import agent_client
from support import Api


def cited_event(api: Api, incident: str, ev: str | None = None, **fields: Any) -> str:
    body: dict[str, Any] = dict(fields)
    if ev:
        body["citations"] = [{"evidence": ev}]
    return str(event(api, incident, **body)["code"])


def test_finding_citing_an_event_that_cites_evidence_is_supported(api: Api, incident: str) -> None:
    evt = cited_event(
        api, incident, evidence(api, incident), description="Login from 185.220.101.47"
    )
    fd = finding(api, incident)["code"]
    out = cite(api, incident, fd, evt)
    assert (out["kind"], out["target"]) == ("event", evt)
    assert out["label"] == "Login from 185.220.101.47"
    assert out["note"] == "cites EV-001"

    detail = get(api, incident, fd)
    assert detail["supported"] is True
    [node] = detail["support"]["tree"]["children"]
    assert (node["code"], node["kind"], node["end"]) == (evt, "event", None)
    assert node["children"][0]["end"] == "evidence"


def test_an_event_without_evidence_leaves_the_finding_unsupported(api: Api, incident: str) -> None:
    evt = cited_event(api, incident)
    fd = finding(api, incident)["code"]
    cite(api, incident, fd, evt)
    detail = get(api, incident, fd)
    assert detail["supported"] is False
    assert detail["support"]["problems"][0]["path"] == [fd, evt]


def test_citing_an_event_checks_the_incident_and_duplicates(api: Api, incident: str) -> None:
    evt = cited_event(api, incident)
    fd = finding(api, incident)["code"]
    path = f"/api/incidents/{incident}/findings/{fd}/citations"
    assert api.as_("m.arden").post(path, json={"target": "EVT-099"}).status_code == 422
    assert api.as_("m.arden").post(path, json={"target": "EVT-1x"}).status_code == 422
    cite(api, incident, fd, evt)
    assert api.as_("m.arden").post(path, json={"target": evt}).status_code == 409


def test_a_cited_event_cannot_be_deleted_until_the_citation_goes(api: Api, incident: str) -> None:
    evt = cited_event(api, incident)
    fd = finding(api, incident)["code"]
    link = cite(api, incident, fd, evt)
    base = f"/api/incidents/{incident}"
    refused = api.as_("m.arden").delete(f"{base}/events/{evt}")
    assert refused.status_code == 409
    assert fd in refused.json()["detail"]
    assert (
        api.as_("m.arden").delete(f"{base}/findings/{fd}/citations/{link['id']}").status_code == 204
    )
    assert api.as_("m.arden").delete(f"{base}/events/{evt}").status_code == 204


def test_a_rejected_event_breaks_the_chain_and_a_refuting_event_is_shown(
    api: Api, incident: str
) -> None:
    evt = cited_event(api, incident, evidence(api, incident))
    fd = finding(api, incident)["code"]
    cite(api, incident, fd, evt)
    rejected = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/review/{evt}/reject", json={"reason": "Wrong host"}
    )
    assert rejected.status_code == 200, rejected.text
    detail = get(api, incident, fd)
    assert detail["supported"] is False
    assert detail["support"]["problems"][0]["kind"] == "rejected"

    other = cited_event(api, incident, evidence(api, incident))
    fd2 = finding(api, incident)["code"]
    out = cite(api, incident, fd2, other, stance="refutes")
    assert out["stance"] == "refutes"
    assert get(api, incident, fd2)["support"]["refuted_by"][0]["kind"] == "event"


def test_a_proposed_event_is_shown_but_not_counted(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    agent = agent_client(api, incident)
    made = agent.post(
        f"/api/incidents/{incident}/events",
        json={
            "description": "Agent guess",
            "time": "2026-11-28T02:25:48Z",
            "citations": [{"evidence": ev}],
        },
    )
    assert made.status_code == 201, made.text
    fd = finding(api, incident)["code"]
    cite(api, incident, fd, made.json()["code"])
    detail = get(api, incident, fd)
    assert detail["supported"] is False
    assert "proposed" in [p["kind"] for p in detail["support"]["problems"]]
