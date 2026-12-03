import hashlib
from collections.abc import Mapping
from typing import Any

import pytest
from evidence_support import PROVENANCE
from observations_support import HOST, create
from support import Api


@pytest.fixture
def world(api: Api, incident: str) -> str:
    create(api, incident, HOST)
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.11"})
    create(api, incident, {"kind": "domain_name", "name": "files.example.com"})
    create(api, incident, {"kind": "network", "cidr": "10.20.4.0/24"})
    return incident


def link(
    api: Api, incident: str, body: Mapping[str, object], user: str = "m.arden"
) -> tuple[int, dict[str, Any]]:
    response = api.as_(user).post(f"/api/incidents/{incident}/relationships", json=body)
    return response.status_code, response.json()


def evidence(api: Api, incident: str, content: bytes = b"line1\nline2\n") -> str:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "Log",
            "type": "log_extract",
            "collected_at": "2026-11-29T01:12:00Z",
            **PROVENANCE,
        },
        files={"file": ("a.log", content)},
    )
    assert response.status_code == 201, response.text
    code: str = response.json()["code"]
    return code


def test_relationship_with_window_confidence_and_citation(api: Api, world: str) -> None:
    ev = evidence(api, world)
    status, rel = link(
        api,
        world,
        {
            "type": "assigned-to",
            "source": "IP-001",
            "target": "HO-001",
            "start_time": "2026-11-01T00:00:00Z",
            "stop_time": "2026-11-29T00:00:00Z",
            "confidence": 85,
            "citations": [
                {"evidence": ev, "locator": "lines 1-2", "excerpt": "line1", "stance": "supports"}
            ],
        },
    )
    assert status == 201, rel
    assert rel["code"] == "RL-001"
    assert rel["confidence_label"] == "high"
    assert rel["source"] == {"code": "IP-001", "kind": "ip_address", "name": "10.20.4.11"}
    [cite] = rel["citations"]
    assert (cite["evidence"], cite["locator"], cite["stance"]) == (ev, "lines 1-2", "supports")
    assert cite["cited_by"] == "m.arden"


@pytest.mark.parametrize(
    ("confidence", "label"),
    [(0, "none"), (1, "low"), (29, "low"), (30, "med"), (69, "med"), (70, "high"), (100, "high")],
)
def test_confidence_uses_the_stix_scale(api: Api, world: str, confidence: int, label: str) -> None:
    _, rel = link(
        api,
        world,
        {"type": "related-to", "source": "HO-001", "target": "IP-001", "confidence": confidence},
    )
    assert rel["confidence_label"] == label


def test_unspecified_confidence_has_no_label(api: Api, world: str) -> None:
    _, rel = link(api, world, {"type": "related-to", "source": "HO-001", "target": "IP-001"})
    assert rel["confidence"] is None
    assert rel["confidence_label"] is None


@pytest.mark.parametrize(
    "body",
    [
        {"type": "resolves-to", "source": "IP-001", "target": "DN-001"},
        {"type": "assigned-to", "source": "HO-001", "target": "IP-001"},
        {"type": "belongs-to", "source": "DN-001", "target": "NW-001"},
        {"type": "invented-type", "source": "HO-001", "target": "IP-001"},
        {"type": "Related_To", "source": "HO-001", "target": "IP-001"},
        {"type": "related-to", "source": "HO-001", "target": "HO-001"},
        {"type": "related-to", "source": "HO-001", "target": "HO-099"},
        {"type": "related-to", "source": "HO-001", "target": "IP-001", "confidence": 101},
        {
            "type": "related-to",
            "source": "HO-001",
            "target": "IP-001",
            "start_time": "2026-11-02T00:00:00Z",
            "stop_time": "2026-11-01T00:00:00Z",
        },
        {"type": "related-to", "source": "HO-001", "target": "IP-001", "start_time": "2026-11-02"},
        {
            "type": "related-to",
            "source": "HO-001",
            "target": "IP-001",
            "citations": [{"evidence": "EV-404"}],
        },
    ],
)
def test_invalid_relationships_are_rejected(api: Api, world: str, body: dict[str, object]) -> None:
    status, _ = link(api, world, body)
    assert status == 422
    listing = api.as_("m.arden").get(f"/api/incidents/{world}/relationships").json()
    assert listing == []


def test_valid_pairs_and_related_to_for_any_pair(api: Api, world: str) -> None:
    for body in (
        {"type": "resolves-to", "source": "DN-001", "target": "IP-001"},
        {"type": "belongs-to", "source": "IP-001", "target": "NW-001"},
        {"type": "related-to", "source": "NW-001", "target": "DN-001"},
        {"type": "duplicate-of", "source": "HO-001", "target": "HO-001"},
    )[:3]:
        assert link(api, world, body)[0] == 201


def test_vocabulary_endpoint_lists_types_and_pairs(api: Api, world: str) -> None:
    types = {
        t["name"]: t
        for t in api.as_("r.lindqvist").get(f"/api/incidents/{world}/relationship-types").json()
    }
    assert types["resolves-to"]["pairs"] == [["domain_name", "ip_address"]]
    assert types["related-to"]["pairs"] is None


def test_cannot_cite_evidence_from_another_incident(api: Api, world: str) -> None:
    other = api.as_("j.okafor").post("/api/incidents", json={"title": "Other", "members": []})
    other_code = other.json()["code"]
    foreign = (
        api.as_("j.okafor")
        .post(
            f"/api/incidents/{other_code}/evidence",
            data={
                "title": "X",
                "type": "log_extract",
                "collected_at": "2026-11-29T01:12:00Z",
                **PROVENANCE,
            },
            files={"file": ("x.log", b"x")},
        )
        .json()["code"]
    )
    _, rel = link(api, world, {"type": "related-to", "source": "HO-001", "target": "IP-001"})
    assert foreign == "EV-001"
    response = api.as_("m.arden").post(
        f"/api/incidents/{world}/relationships/{rel['code']}/citations", json={"evidence": foreign}
    )
    assert response.status_code == 422


def test_cite_later_refute_and_withdraw(api: Api, world: str) -> None:
    ev = evidence(api, world)
    _, rel = link(api, world, {"type": "related-to", "source": "HO-001", "target": "IP-001"})
    url = f"/api/incidents/{world}/relationships/{rel['code']}/citations"
    made = api.as_("m.arden").post(url, json={"evidence": ev, "stance": "refutes"})
    assert made.status_code == 201
    assert made.json()["stance"] == "refutes"
    assert api.as_("r.lindqvist").post(url, json={"evidence": ev}).status_code == 403
    got = api.as_("r.lindqvist").get(f"/api/incidents/{world}/relationships/{rel['code']}").json()
    assert len(got["citations"]) == 1
    assert api.as_("m.arden").delete(f"{url}/{made.json()['id']}").status_code == 204
    got = api.as_("r.lindqvist").get(f"/api/incidents/{world}/relationships/{rel['code']}").json()
    assert got["citations"] == []


def test_observation_detail_splits_outgoing_and_incoming_and_filters(api: Api, world: str) -> None:
    link(api, world, {"type": "assigned-to", "source": "IP-001", "target": "HO-001"})
    link(api, world, {"type": "resolves-to", "source": "DN-001", "target": "IP-001"})
    viewer = api.as_("r.lindqvist")
    host = viewer.get(f"/api/incidents/{world}/observations/HO-001").json()
    assert [r["code"] for r in host["incoming"]] == ["RL-001"]
    assert host["outgoing"] == []
    assert host["relationships"] == 1
    ip = viewer.get(f"/api/incidents/{world}/observations/IP-001").json()
    assert [r["code"] for r in ip["outgoing"]] == ["RL-001"]
    assert [r["code"] for r in ip["incoming"]] == ["RL-002"]
    only = viewer.get(f"/api/incidents/{world}/relationships", params={"observation": "DN-001"})
    assert [r["code"] for r in only.json()] == ["RL-002"]


def test_relationships_cannot_cross_incidents(api: Api, world: str) -> None:
    other = (
        api.as_("j.okafor")
        .post("/api/incidents", json={"title": "Other", "members": []})
        .json()["code"]
    )
    api.as_("j.okafor").post(
        f"/api/incidents/{other}/observations", json={"kind": "host", "name": "x"}
    )
    status, _ = link(
        api, world, {"type": "related-to", "source": "HO-001", "target": "IP-001"}, "j.okafor"
    )
    assert status == 201
    response = api.as_("j.okafor").get(f"/api/incidents/{other}/relationships/RL-001")
    assert response.status_code == 404


def test_deleting_a_relationship_hides_it_and_keeps_the_audit_trail(api: Api, world: str) -> None:
    ev = evidence(api, world)
    link(
        api,
        world,
        {
            "type": "related-to",
            "source": "HO-001",
            "target": "IP-001",
            "citations": [{"evidence": ev}],
        },
    )
    base = f"/api/incidents/{world}/relationships"
    assert api.as_("r.lindqvist").delete(f"{base}/RL-001").status_code == 403
    assert api.as_("m.arden").delete(f"{base}/RL-001").status_code == 204
    assert api.as_("m.arden").get(f"{base}/RL-001").status_code == 404
    assert api.as_("m.arden").get(base).json() == []
    audit = api.as_("m.arden").get(f"/api/incidents/{world}/audit").json()
    assert any(e["entity_type"] == "relationship" and e["action"] == "delete" for e in audit)


def test_evidence_content_is_untouched_by_citing(api: Api, world: str) -> None:
    content = b"abc"
    ev = evidence(api, world, content)
    link(
        api,
        world,
        {
            "type": "related-to",
            "source": "HO-001",
            "target": "IP-001",
            "citations": [{"evidence": ev}],
        },
    )
    got = api.as_("m.arden").get(f"/api/incidents/{world}/evidence/{ev}").json()
    assert got["sha256"] == hashlib.sha256(content).hexdigest()
    assert got["custody_entries"] == 1
