from typing import Any

from events_support import event, evidence, host, skew
from findings_support import cite, finding, get
from imports_support import bundle, comms, importer, ip, listing, load, send
from imports_support import host as bundle_host
from observations_support import create
from report_support import export, preview
from review_support import agent_client, agent_observation, queue, review
from support import Api

from imladris.server.features.imports.bundle import BUNDLE_VERSION


def _timeline(api: Api, incident: str) -> list[dict[str, Any]]:
    out = api.as_("m.arden").get(f"/api/incidents/{incident}/timeline").json()
    return [e for e in out["events"] if e["code"] != "EVT-001"]


def test_only_an_accepted_clock_skew_shifts_the_timeline(api: Api, incident: str) -> None:
    h = host(api, incident)
    ev = evidence(api, incident)
    event(api, incident, time="2026-11-28T02:25:48Z", observations=[h])
    agent_client(api, incident).put(
        f"/api/incidents/{incident}/hosts/{h}/clock-skew",
        json={"offset_seconds": 192, "citations": [{"evidence": ev}]},
    )

    (before,) = _timeline(api, incident)
    review(api, incident, "CS-001", "accept")
    (after,) = _timeline(api, incident)

    assert (before["time"], before["skew"]) == ("2026-11-28T02:25:48Z", None)
    assert after["time"] == "2026-11-28T02:29:00Z"
    assert after["skew"]["code"] == "CS-001"


def test_a_rejected_clock_skew_never_applies(api: Api, incident: str) -> None:
    h = host(api, incident)
    ev = evidence(api, incident)
    event(api, incident, time="2026-11-28T02:25:48Z", observations=[h])
    agent_client(api, incident).put(
        f"/api/incidents/{incident}/hosts/{h}/clock-skew",
        json={"offset_seconds": 192, "citations": [{"evidence": ev}]},
    )

    review(api, incident, "CS-001", "reject", reason="Wrong host")

    assert _timeline(api, incident)[0]["time"] == "2026-11-28T02:25:48Z"


def test_a_finding_resting_on_an_unreviewed_observation_waits_for_its_review(
    api: Api, incident: str
) -> None:
    ev = evidence(api, incident)
    mine = create(api, incident, {"kind": "host", "name": "fs-fin-01"})["code"]
    ip_code = agent_observation(api, incident, {"kind": "ip_address", "address": "10.9.9.9"})[
        "code"
    ]
    rl = (
        api.as_("m.arden")
        .post(
            f"/api/incidents/{incident}/relationships",
            json={
                "type": "communicates-with",
                "source": mine,
                "target": ip_code,
                "citations": [{"evidence": ev}],
            },
        )
        .json()["code"]
    )
    fd = finding(api, incident, "fs-fin-01 talked to 10.9.9.9")["code"]
    cite(api, incident, fd, rl)

    waiting = get(api, incident, fd)
    review(api, incident, ip_code, "accept")
    accepted = get(api, incident, fd)
    review(api, incident, ip_code, "reject", reason="Scanner noise")
    rejected = get(api, incident, fd)
    detail = api.as_("m.arden").get(f"/api/incidents/{incident}/review/{ip_code}").json()

    assert waiting["support"]["supported"] is False
    assert "proposed link: " + ip_code in waiting["support"]["problems"][-1]["detail"]
    assert accepted["support"]["supported"] is True
    assert rejected["support"]["supported"] is False
    assert f"rejected link: {ip_code} rejected by m.arden" in {
        p["detail"] for p in rejected["support"]["problems"]
    }
    assert [r["code"] for r in detail["relied_on_by"]] == [fd]


def test_the_report_leaves_out_a_finding_that_rests_on_a_rejected_observation(
    api: Api, incident: str
) -> None:
    ev = evidence(api, incident)
    mine = create(api, incident, {"kind": "host", "name": "fs-fin-01"})["code"]
    bad = agent_observation(api, incident, {"kind": "ip_address", "address": "10.9.9.9"})
    rl = (
        api.as_("m.arden")
        .post(
            f"/api/incidents/{incident}/relationships",
            json={
                "type": "communicates-with",
                "source": mine,
                "target": bad["code"],
                "citations": [{"evidence": ev}],
            },
        )
        .json()["code"]
    )
    fd = finding(api, incident, "Talked to 10.9.9.9")["code"]
    cite(api, incident, fd, rl)
    review(api, incident, bad["code"], "accept")
    assert [f["code"] for f in preview(api, incident)["findings"]] == [fd]

    review(api, incident, bad["code"], "reject", reason="Scanner noise")

    assert preview(api, incident)["findings"] == []


def test_a_bundle_carries_review_state_and_a_human_import_restores_it(
    api: Api, incident: str
) -> None:
    mine = create(api, incident, {"kind": "host", "name": "mine"})["code"]
    theirs = agent_observation(api, incident, {"kind": "host", "name": "theirs"})
    dropped = agent_observation(api, incident, {"kind": "host", "name": "dropped"})
    review(api, incident, dropped["code"], "reject", reason="Noise")
    h = host(api, incident, "skewed")
    skew(api, incident, h, 60, evidence(api, incident))

    exported = export(api, incident, "json", user="j.okafor").json()

    states = {
        r["id"]: r["review_state"]
        for r in exported["records"]
        if r["type"] in ("observation", "clock_skew")
    }
    assert exported["bundle_version"] == BUNDLE_VERSION
    assert states[f"obs:{mine}"] == "accepted"
    assert states[f"obs:{theirs['code']}"] == "proposed"
    assert states[f"obs:{dropped['code']}"] == "rejected"
    assert states[f"skew:{h}"] == "accepted"


def test_a_human_import_can_leave_an_observation_proposed(api: Api, incident: str) -> None:
    body = bundle(bundle_host())
    body["bundle_version"] = BUNDLE_VERSION
    body["records"][0]["review_state"] = "proposed"

    load(api, incident, body)

    assert [(i["code"], i["kind"]) for i in queue(api, incident)["items"]] == [
        ("HO-001", "observation")
    ]


def test_an_agent_import_proposes_observations_and_a_clock_skew(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    body = bundle(bundle_host(), ip(), comms())
    body["bundle_version"] = BUNDLE_VERSION
    body["records"].append(
        {
            "type": "clock_skew",
            "id": "s1",
            "host": "h1",
            "offset_seconds": 60,
            "citations": [{"evidence": ev}],
        }
    )

    code = send(importer(api, incident), incident, body).json()["batch"]["code"]

    records = {r["type"]: r for r in listing(api, incident, f"imports/{code}/records")["items"]}
    assert records["clock_skew"]["code"] == "CS-001"
    assert records["clock_skew"]["review_state"] == "proposed"
    assert records["observation"]["review_state"] == "proposed"
    kinds = {i["kind"] for i in queue(api, incident)["items"]}
    assert kinds == {"observation", "clock_skew", "relationship"}
    skew_view = api.as_("m.arden").get(f"/api/incidents/{incident}/hosts/HO-001/clock-skew").json()
    assert skew_view["code"] == "CS-001"
