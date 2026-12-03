from typing import Any

import pytest
from evidence_support import upload
from observations_support import create
from review_support import agent_observation, review
from support import Api


def link(
    api: Api, incident: str, source: str, rtype: str, target: str, **extra: object
) -> dict[str, Any]:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/relationships",
        json={"type": rtype, "source": source, "target": target, **extra},
    )
    assert response.status_code == 201, response.text
    out: dict[str, Any] = response.json()
    return out


@pytest.fixture
def chain(api: Api, incident: str) -> str:
    """HO-001 -> IP-001 -> DN-001 -> NW-001 style chain: A - B - C - D, plus a stray E."""
    create(api, incident, {"kind": "host", "name": "fs-fin-01"})
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.11"})
    create(api, incident, {"kind": "domain_name", "name": "fs-fin-01.corp.example"})
    create(api, incident, {"kind": "network", "cidr": "10.20.4.0/24"})
    create(api, incident, {"kind": "ip_address", "address": "185.220.101.47"})
    link(api, incident, "IP-001", "assigned-to", "HO-001")
    link(api, incident, "DN-001", "resolves-to", "IP-001")
    link(api, incident, "IP-001", "belongs-to", "NW-001")
    return incident


def graph(api: Api, incident: str, user: str = "r.lindqvist", **params: Any) -> dict[str, Any]:
    response = api.as_(user).get(f"/api/incidents/{incident}/graph", params=params)
    assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out


def codes(g: dict[str, Any]) -> set[str]:
    return {n["code"] for n in g["nodes"]}


def test_depth_one_shows_direct_neighbours_and_what_a_further_hop_adds(
    api: Api, chain: str
) -> None:
    g = graph(api, chain, root="HO-001", depth=1)
    assert codes(g) == {"HO-001", "IP-001"}
    assert [e["code"] for e in g["edges"]] == ["RL-001"]
    assert g["total_observations"] == 5
    assert g["next_hop_adds"] == 2
    ip = next(n for n in g["nodes"] if n["code"] == "IP-001")
    assert ip["hidden_neighbours"] == 2
    assert ip["depth"] == 1


def test_depth_two_reaches_second_hop(api: Api, chain: str) -> None:
    g = graph(api, chain, root="HO-001", depth=2)
    assert codes(g) == {"HO-001", "IP-001", "DN-001", "NW-001"}
    assert g["next_hop_adds"] == 0
    assert len(g["edges"]) == 3


def test_expanding_a_node_adds_its_neighbours_only(api: Api, chain: str) -> None:
    g = graph(api, chain, root="DN-001", depth=1)
    assert codes(g) == {"DN-001", "IP-001"}
    g = graph(api, chain, root="DN-001", depth=1, expand="IP-001")
    assert codes(g) == {"DN-001", "IP-001", "HO-001", "NW-001"}


def test_filter_by_relationship_type(api: Api, chain: str) -> None:
    g = graph(api, chain, root="IP-001", depth=2, type="belongs-to")
    assert codes(g) == {"IP-001", "NW-001"}
    assert g["available_types"] == ["assigned-to", "belongs-to", "resolves-to"]


def test_time_window_keeps_overlapping_and_untimed_relationships(api: Api, incident: str) -> None:
    create(api, incident, {"kind": "host", "name": "a"})
    for address in ("10.0.0.1", "10.0.0.2", "10.0.0.3"):
        create(api, incident, {"kind": "ip_address", "address": address})
    link(
        api,
        incident,
        "IP-001",
        "assigned-to",
        "HO-001",
        start_time="2026-11-01T00:00:00Z",
        stop_time="2026-11-10T00:00:00Z",
    )
    link(
        api,
        incident,
        "IP-002",
        "assigned-to",
        "HO-001",
        start_time="2026-11-20T00:00:00Z",
        stop_time="2026-11-25T00:00:00Z",
    )
    link(api, incident, "IP-003", "assigned-to", "HO-001")
    g = graph(api, incident, root="HO-001", depth=1, since="2026-11-15T00:00:00Z")
    assert {e["code"] for e in g["edges"]} == {"RL-002", "RL-003"}
    g = graph(api, incident, root="HO-001", depth=1, until="2026-11-05T00:00:00Z")
    assert {e["code"] for e in g["edges"]} == {"RL-001", "RL-003"}


def test_edge_carries_citations_linking_to_evidence(api: Api, incident: str) -> None:
    create(api, incident, {"kind": "host", "name": "a"})
    create(api, incident, {"kind": "ip_address", "address": "10.0.0.1"})
    upload(api, incident, title="Sysmon export")
    link(
        api,
        incident,
        "IP-001",
        "assigned-to",
        "HO-001",
        citations=[{"evidence": "EV-001", "locator": "record 7", "excerpt": "seen"}],
    )
    [edge] = graph(api, incident, root="HO-001")["edges"]
    assert edge["source"] == "IP-001"
    assert edge["target"] == "HO-001"
    [cite] = edge["citations"]
    assert (cite["evidence"], cite["evidence_title"], cite["locator"]) == (
        "EV-001",
        "Sysmon export",
        "record 7",
    )
    assert cite["restricted"] is False


def test_restricted_evidence_citation_shows_only_its_code_to_unnamed_members(
    api: Api, incident: str
) -> None:
    create(api, incident, {"kind": "host", "name": "a"})
    create(api, incident, {"kind": "ip_address", "address": "10.0.0.1"})
    upload(api, incident, title="Secret", restricted_to="m.arden")
    link(
        api,
        incident,
        "IP-001",
        "assigned-to",
        "HO-001",
        citations=[{"evidence": "EV-001", "locator": "record 7", "excerpt": "secret text"}],
    )
    [cite] = graph(api, incident, root="HO-001")["edges"][0]["citations"]
    assert cite["restricted"] is True
    assert (cite["evidence_title"], cite["locator"], cite["excerpt"]) == (None, "", "")
    [cite] = graph(api, incident, user="m.arden", root="HO-001")["edges"][0]["citations"]
    assert cite["restricted"] is False
    assert cite["excerpt"] == "secret text"


def test_unknown_root_is_404_and_non_members_cannot_look(api: Api, chain: str) -> None:
    assert (
        api.as_("r.lindqvist")
        .get(f"/api/incidents/{chain}/graph", params={"root": "HO-099"})
        .status_code
        == 404
    )
    assert (
        api.as_("k.mensah")
        .get(f"/api/incidents/{chain}/graph", params={"root": "HO-001"})
        .status_code
        == 404
    )


def test_nodes_carry_their_verdicts(api: Api, incident: str) -> None:
    create(api, incident, {"kind": "host", "name": "fs-fin-01"})
    create(api, incident, {"kind": "ip_address", "address": "185.220.101.47"})
    ev = str(upload(api, incident)["code"])
    link(api, incident, "HO-001", "communicates-with", "IP-001")
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations/IP-001/verdicts",
        json={"verdict": "malicious", "confidence": 85, "citations": [{"evidence": ev}]},
    )
    graph = (
        api.as_("r.lindqvist")
        .get(f"/api/incidents/{incident}/graph", params={"root": "HO-001"})
        .json()
    )
    nodes = {n["code"]: n for n in graph["nodes"]}
    assert nodes["HO-001"]["verdicts"] == []
    [verdict] = nodes["IP-001"]["verdicts"]
    assert verdict["code"] == "VD-001"
    assert verdict["verdict"] == "malicious"
    assert verdict["review_state"] == "accepted"
    assert verdict["confidence_label"] == "high"


def _agent_ip(api: Api, incident: str, address: str) -> str:
    return str(agent_observation(api, incident, {"kind": "ip_address", "address": address})["code"])


def test_proposed_observations_are_drawn_flagged_and_hidden_by_the_accepted_filter(
    api: Api, chain: str
) -> None:
    ip = _agent_ip(api, chain, "10.9.9.9")
    link(api, chain, "HO-001", "communicates-with", ip)

    shown = graph(api, chain, root="HO-001", depth=1)
    accepted = graph(api, chain, root="HO-001", depth=1, review_state="accepted")

    node = next(n for n in shown["nodes"] if n["code"] == ip)
    assert (node["review_state"], node["author_kind"]) == ("proposed", "agent")
    assert next(n for n in shown["nodes"] if n["code"] == "HO-001")["review_state"] == "accepted"
    assert ip not in codes(accepted)
    assert all(ip not in (e["source"], e["target"]) for e in accepted["edges"])


def test_rejected_observations_are_never_drawn(api: Api, chain: str) -> None:
    ip = _agent_ip(api, chain, "10.9.9.9")
    link(api, chain, "HO-001", "communicates-with", ip)
    review(api, chain, ip, "reject", reason="Scanner noise")

    g = graph(api, chain, root="HO-001", depth=1)

    assert ip not in codes(g)
    assert all(ip not in (e["source"], e["target"]) for e in g["edges"])
