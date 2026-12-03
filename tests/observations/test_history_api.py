from typing import Any

from merge_support import merge
from observations_support import HOST, create, evidence, link
from support import Api


def _world(api: Api, incident: str) -> None:
    create(api, incident, HOST)
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.11"})
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.12"})
    evidence(api, incident)


def _history(api: Api, incident: str, code: str, query: str = "") -> Any:
    response = api.as_("m.arden").get(
        f"/api/incidents/{incident}/observations/{code}/history{query}"
    )
    assert response.status_code == 200, response.text
    return response.json()


def _edit(api: Api, incident: str, code: str, **body: object) -> None:
    done = api.as_("m.arden").patch(f"/api/incidents/{incident}/observations/{code}", json=body)
    assert done.status_code == 200, done.text


def test_history_names_the_action_and_the_changed_fields(api: Api, incident: str) -> None:
    _world(api, incident)
    _edit(api, incident, "HO-001", os="Windows Server 2022")
    rows = _history(api, incident, "HO-001")["entries"]
    assert [(r["subject"], r["action"]) for r in rows] == [
        ("Observation HO-001", "edited"),
        ("Observation HO-001", "created"),
    ]
    assert rows[0]["changes"] == [
        {"field": "os", "before": "Windows Server 2019", "after": "Windows Server 2022"}
    ]


def test_history_survives_a_busy_incident_and_pages_with_a_cursor(api: Api, incident: str) -> None:
    _world(api, incident)
    create(api, incident, {**HOST, "name": "fs-fin-02"})
    for n in range(12):
        _edit(api, incident, "HO-002", os=f"Windows {n}")
    _edit(api, incident, "HO-001", os="Windows Server 2022")
    first = _history(api, incident, "HO-001", "?limit=1")
    assert (first["total"], len(first["entries"])) == (2, 1)
    rest = _history(api, incident, "HO-001", f"?limit=5&cursor={first['next_cursor']}")
    assert [r["action"] for r in rest["entries"]] == ["created"]
    assert rest["next_cursor"] is None


def test_history_includes_relationships_citations_and_merges(api: Api, incident: str) -> None:
    _world(api, incident)
    status, _ = link(api, incident, {"type": "assigned-to", "source": "IP-001", "target": "HO-001"})
    assert status == 201
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations/IP-001/citations", json={"evidence": "EV-001"}
    )
    assert merge(api, incident, "IP-002", "IP-001", resolutions={"address": "survivor"}).is_success
    subjects = {
        (r["subject"].split()[0], r["action"]) for r in _history(api, incident, "IP-001")["entries"]
    }
    assert {
        ("Relationship", "created"),
        ("Citation", "created"),
        ("Merge", "created"),
        ("Observation", "merged"),
    } <= subjects
    assert ("Observation", "merged") in {
        (r["subject"].split()[0], r["action"]) for r in _history(api, incident, "IP-002")["entries"]
    }


def test_audit_limit_is_bounded(api: Api, incident: str) -> None:
    for bad in (0, -1, 1001):
        got = api.as_("m.arden").get(f"/api/incidents/{incident}/audit", params={"limit": bad})
        assert got.status_code == 422
    assert api.as_("m.arden").get(f"/api/incidents/{incident}/audit?limit=1000").status_code == 200
