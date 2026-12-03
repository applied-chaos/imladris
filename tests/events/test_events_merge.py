from typing import Any

from events_support import event
from observations_support import HOST, create, evidence
from support import Api


def setup(api: Api, incident: str) -> None:
    create(api, incident, HOST)
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.11"})
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.12"})
    evidence(api, incident)


def merge(api: Api, incident: str) -> Any:
    return api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations/IP-002/merge",
        json={
            "into": "IP-001",
            "resolutions": {"address": "survivor"},
            "citations": [{"evidence": "EV-001"}],
        },
    )


def linked(api: Api, incident: str, code: str) -> list[str]:
    got = api.as_("m.arden").get(f"/api/incidents/{incident}/events/{code}").json()
    return sorted(o["code"] for o in got["observations"])


def test_events_move_to_the_survivor_and_back(api: Api, incident: str) -> None:
    setup(api, incident)
    event(api, incident, observations=["IP-002", "HO-001"])
    event(api, incident, observations=["IP-002", "IP-001"])
    event(api, incident, observations=["HO-001"])
    preview = api.as_("m.arden").get(
        f"/api/incidents/{incident}/observations/IP-002/merge-preview?into=IP-001"
    )
    assert {m["name"]: m["count"] for m in preview.json()["moves"]}["events"] == 2

    response = merge(api, incident)
    assert response.status_code == 201, response.text
    assert linked(api, incident, "EVT-002") == ["HO-001", "IP-001"]
    assert linked(api, incident, "EVT-003") == ["IP-001"]

    merge_id = api.as_("m.arden").get(f"/api/incidents/{incident}/observations/IP-001/merges")
    reverse = api.as_("m.arden").post(
        f"/api/incidents/{incident}/merges/{merge_id.json()[0]['id']}/reverse"
    )
    assert reverse.status_code == 200, reverse.text
    assert linked(api, incident, "EVT-002") == ["HO-001", "IP-002"]
    assert linked(api, incident, "EVT-003") == ["IP-001", "IP-002"]


def test_timeline_filters_by_any_linked_observation(api: Api, incident: str) -> None:
    setup(api, incident)
    event(api, incident, observations=["IP-002"])
    event(api, incident, observations=["IP-001"])
    got = api.as_("m.arden").get(f"/api/incidents/{incident}/timeline?observation=IP-002").json()
    assert [e["code"] for e in got["events"]] == ["EVT-002"]
