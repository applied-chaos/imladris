from evidence_support import upload
from imports_support import bundle, comms, event, host, importer, ip, listing, load, send
from observations_support import create
from review_support import queue
from support import Api


def test_review_queue_shows_the_import_and_filters_by_it(api: Api, incident: str) -> None:
    ev = str(upload(api, incident, content=b"a")["code"])
    client = importer(api, incident)
    code = send(
        client,
        incident,
        bundle(host(), ip(), {**comms(), "citations": [{"evidence": ev}]}, event()),
    ).json()["batch"]["code"]
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/findings", json={"statement": "Manual finding"}
    )
    manual = create(api, incident, {"kind": "host", "name": "other"})
    manual_rel = (
        api.as_("m.arden")
        .post(
            f"/api/incidents/{incident}/relationships",
            json={"type": "related-to", "source": manual["code"], "target": "HO-001"},
        )
        .json()
    )
    assert manual_rel["review_state"] == "accepted"

    everything = queue(api, incident)
    from_import = queue(api, incident, **{"import": code})
    none = queue(api, incident, **{"import": "none"})

    assert {i["code"]: i["import_code"] for i in everything["items"]} == {
        "RL-001": code,
        "EVT-002": code,
    }
    assert everything["imports"] == [{"code": code, "count": 2}]
    assert everything["without_import"] == 0
    assert {i["code"] for i in from_import["items"]} == {"RL-001", "EVT-002"}
    assert none["items"] == []


def test_queue_import_filter_separates_agent_claims_from_other_sources(
    api: Api, incident: str
) -> None:
    from review_support import agent_client

    client = importer(api, incident)
    code = send(client, incident, bundle(host(), event())).json()["batch"]["code"]
    triage = agent_client(api, incident)
    triage.post(f"/api/incidents/{incident}/findings", json={"statement": "By another agent"})

    from_import = queue(api, incident, **{"import": code})
    none = queue(api, incident, **{"import": "none"})
    everything = queue(api, incident)

    assert [i["code"] for i in from_import["items"]] == ["EVT-002"]
    assert [i["code"] for i in none["items"]] == ["FD-001"]
    assert none["items"][0]["import_code"] is None
    assert everything["imports"] == [{"code": code, "count": 1}]
    assert everything["without_import"] == 1


def test_observation_says_which_import_created_it(api: Api, incident: str) -> None:
    client = importer(api, incident)
    code = send(client, incident, bundle(host())).json()["batch"]["code"]
    manual = create(api, incident, {"kind": "host", "name": "typed-by-hand"})

    imported = listing(api, incident, "observations/HO-001")
    by_hand = listing(api, incident, f"observations/{manual['code']}")

    assert imported["source_import"] == {
        "code": code,
        "author": "agent:edr-import",
        "author_kind": "agent",
        "review_state": "accepted",
    }
    assert by_hand["source_import"] is None


def test_merge_preview_carries_the_source_import_of_both_records(api: Api, incident: str) -> None:
    load(api, incident, bundle(ip("a", "10.0.0.1")), user="j.okafor")
    client = importer(api, incident)
    send(client, incident, bundle(ip("b", "10.0.0.2")))

    preview = listing(api, incident, "observations/IP-002/merge-preview?into=IP-001")

    assert preview["survivor"]["source_import"]["code"] == "IM-001"
    assert preview["survivor"]["source_import"]["author"] == "j.okafor"
    assert preview["absorbed"]["source_import"]["code"] == "IM-002"
    assert preview["absorbed"]["source_import"]["author_kind"] == "agent"
