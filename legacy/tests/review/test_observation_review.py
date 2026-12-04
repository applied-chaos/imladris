from typing import Any

from events_support import evidence, host, skew
from observations_support import HOST, create
from review_support import agent_client, agent_observation, queue, review
from support import Api


def _agent_host(api: Api, incident: str, name: str = "wks-fin-14") -> dict[str, Any]:
    return agent_observation(api, incident, {**HOST, "name": name})


def _agent_skew(api: Api, incident: str, host_code: str, ev: str) -> None:
    response = agent_client(api, incident).put(
        f"/api/incidents/{incident}/hosts/{host_code}/clock-skew",
        json={"offset_seconds": 192, "citations": [{"evidence": ev}]},
    )
    assert response.status_code == 200, response.text


def test_agent_observations_start_proposed_and_human_ones_accepted(api: Api, incident: str) -> None:
    mine = create(api, incident, HOST)
    theirs = _agent_host(api, incident)

    assert (mine["review_state"], mine["author_kind"]) == ("accepted", "human")
    assert (theirs["review_state"], theirs["author_kind"]) == ("proposed", "agent")
    q = queue(api, incident)
    assert [(i["code"], i["kind"]) for i in q["items"]] == [(theirs["code"], "observation")]
    assert q["counts"]["observation"] == 1
    assert q["counts"]["clock_skew"] == 0
    assert [i["code"] for i in queue(api, incident, kind="observation")["items"]] == [
        theirs["code"]
    ]
    assert queue(api, incident, kind="finding")["items"] == []


def test_observation_is_accepted_without_citations_and_rejected_with_a_reason(
    api: Api, incident: str
) -> None:
    keep = _agent_host(api, incident, "keep")["code"]
    drop = _agent_host(api, incident, "drop")["code"]

    shown = api.as_("m.arden").get(f"/api/incidents/{incident}/review/{keep}").json()
    assert (shown["kind"], shown["support"], shown["support_detail"]) == (
        "observation",
        None,
        None,
    )
    assert review(api, incident, keep, "accept")["review_state"] == "accepted"
    refused = api.as_("m.arden").post(f"/api/incidents/{incident}/review/{drop}/reject", json={})
    assert refused.status_code == 422
    done = review(api, incident, drop, "reject", reason="Not ours")
    assert (done["review_state"], done["reason"], done["reviewed_by"]) == (
        "rejected",
        "Not ours",
        "m.arden",
    )
    assert queue(api, incident)["items"] == []
    got = api.as_("m.arden").get(f"/api/incidents/{incident}/observations/{drop}").json()
    assert got["review_state"] == "rejected"


def test_bulk_accept_takes_observations_and_skews_without_support(api: Api, incident: str) -> None:
    a = _agent_host(api, incident, "a")["code"]
    b = _agent_host(api, incident, "b")["code"]

    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/review/accept", json={"codes": [a, b]}
    )

    assert response.status_code == 200, response.text
    assert [c["review_state"] for c in response.json()] == ["accepted", "accepted"]


def test_agent_clock_skew_is_reviewable_by_its_own_code(api: Api, incident: str) -> None:
    h = host(api, incident)
    ev = evidence(api, incident)
    _agent_skew(api, incident, h, ev)

    q = queue(api, incident)
    (item,) = q["items"]
    assert (item["kind"], item["code"], item["claim"]) == (
        "clock_skew",
        "CS-001",
        "Clock Skew of fs-fin-01",
    )
    assert q["counts"]["clock_skew"] == 1
    shown = api.as_("m.arden").get(f"/api/incidents/{incident}/hosts/{h}/clock-skew").json()
    assert (shown["code"], shown["review_state"]) == ("CS-001", "proposed")

    assert review(api, incident, "CS-001", "accept")["review_state"] == "accepted"
    again = api.as_("m.arden").get(f"/api/incidents/{incident}/hosts/{h}/clock-skew").json()
    assert again["review_state"] == "accepted"


def test_human_clock_skew_is_accepted_and_never_queued(api: Api, incident: str) -> None:
    h = host(api, incident)
    shown = skew(api, incident, h, 192, evidence(api, incident))

    assert (shown["code"], shown["review_state"]) == ("CS-001", "accepted")
    assert queue(api, incident)["items"] == []


def test_an_agent_cannot_replace_an_accepted_clock_skew(api: Api, incident: str) -> None:
    h = host(api, incident)
    ev = evidence(api, incident)
    skew(api, incident, h, 60, ev)

    response = agent_client(api, incident).put(
        f"/api/incidents/{incident}/hosts/{h}/clock-skew",
        json={"offset_seconds": 192, "citations": [{"evidence": ev}]},
    )

    assert response.status_code == 409
    kept = api.as_("m.arden").get(f"/api/incidents/{incident}/hosts/{h}/clock-skew").json()
    assert (kept["offset_seconds"], kept["review_state"]) == (60, "accepted")


def test_a_merged_away_observation_leaves_the_queue_and_the_preview_flags_it(
    api: Api, incident: str
) -> None:
    keep = create(api, incident, HOST)["code"]
    dup = _agent_host(api, incident, "fs-fin-01b")["code"]
    assert dup in [i["code"] for i in queue(api, incident)["items"]]
    ev = evidence(api, incident)
    base = f"/api/incidents/{incident}/observations/{dup}"

    preview = api.as_("m.arden").get(f"{base}/merge-preview", params={"into": keep}).json()
    merged = api.as_("m.arden").post(
        f"{base}/merge",
        json={
            "into": keep,
            "resolutions": {"name": "survivor"},
            "citations": [{"evidence": ev}],
        },
    )

    assert preview["proposed"] == [
        {"code": dup, "author": "agent:triage-bot", "author_kind": "agent"}
    ]
    assert merged.status_code == 201, merged.text
    assert queue(api, incident)["items"] == []
