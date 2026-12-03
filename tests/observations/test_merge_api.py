from typing import Any

import pytest
from observations_support import HOST, create, evidence, link
from support import Api


def merge(
    api: Api,
    incident: str,
    absorbed: str,
    into: str,
    *,
    resolutions: dict[str, str] | None = None,
    citations: list[dict[str, Any]] | None = None,
    user: str = "m.arden",
) -> Any:
    return api.as_(user).post(
        f"/api/incidents/{incident}/observations/{absorbed}/merge",
        json={
            "into": into,
            "resolutions": resolutions or {},
            "citations": citations if citations is not None else [{"evidence": "EV-001"}],
        },
    )


@pytest.fixture
def world(api: Api, incident: str) -> str:
    """HO-001 Host, IP-001 and IP-002 (the duplicate pair), NW-001, DN-001; EV-001."""
    create(api, incident, HOST)
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.11"})
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.12"})
    create(api, incident, {"kind": "network", "cidr": "10.20.4.0/24"})
    create(api, incident, {"kind": "domain_name", "name": "files.example.com"})
    evidence(api, incident)
    return incident


def get(api: Api, incident: str, path: str, user: str = "m.arden") -> Any:
    return api.as_(user).get(f"/api/incidents/{incident}{path}")


def test_merge_records_duplicate_of_with_citation_and_tombstones(api: Api, world: str) -> None:
    response = merge(
        api,
        world,
        "IP-002",
        "IP-001",
        resolutions={"address": "survivor"},
        citations=[{"evidence": "EV-001", "locator": "record 1", "excerpt": "same lease"}],
    )
    assert response.status_code == 201, response.text
    body = response.json()
    assert body["absorbed"] == "IP-002"
    assert body["survivor"]["code"] == "IP-001"
    rel = body["duplicate_of"]
    assert (rel["type"], rel["source"]["code"], rel["target"]["code"]) == (
        "duplicate-of",
        "IP-002",
        "IP-001",
    )
    assert [c["locator"] for c in rel["citations"]] == ["record 1"]

    tomb = get(api, world, "/observations/IP-002").json()
    assert tomb["merged_into"] == "IP-001"
    assert tomb["code"] == "IP-002"
    codes = [o["code"] for o in get(api, world, "/observations").json()]
    assert "IP-002" not in codes
    assert "IP-001" in codes


def test_relationships_and_citations_move_to_survivor(api: Api, world: str) -> None:
    link(api, world, {"type": "assigned-to", "source": "IP-001", "target": "HO-001"})
    status, moved = link(
        api,
        world,
        {
            "type": "belongs-to",
            "source": "IP-002",
            "target": "NW-001",
            "citations": [{"evidence": "EV-001", "stance": "supports"}],
        },
    )
    assert status == 201
    link(api, world, {"type": "resolves-to", "source": "DN-001", "target": "IP-002"})

    assert (
        merge(api, world, "IP-002", "IP-001", resolutions={"address": "survivor"}).status_code
        == 201
    )

    detail = get(api, world, "/observations/IP-001").json()
    out = {r["code"]: r for r in detail["outgoing"]}
    assert out[moved["code"]]["source"]["code"] == "IP-001"
    assert len(out[moved["code"]]["citations"]) == 1
    incoming = {r["type"]: r["source"]["code"] for r in detail["incoming"]}
    assert incoming == {"resolves-to": "DN-001", "duplicate-of": "IP-002"}
    assert get(api, world, "/observations/IP-002").json()["outgoing"][0]["type"] == "duplicate-of"


def test_relationship_between_the_pair_is_dropped_not_self_looped(api: Api, world: str) -> None:
    status, between = link(
        api, world, {"type": "related-to", "source": "IP-002", "target": "IP-001"}
    )
    assert status == 201
    assert (
        merge(api, world, "IP-002", "IP-001", resolutions={"address": "survivor"}).status_code
        == 201
    )
    assert get(api, world, f"/relationships/{between['code']}").status_code == 404


def test_conflicts_need_a_resolution(api: Api, world: str) -> None:
    response = merge(api, world, "IP-002", "IP-001")
    assert response.status_code == 422
    assert "address" in response.text


def test_resolution_keeps_absorbed_value_and_both(api: Api, world: str) -> None:
    create(api, world, {**HOST, "name": "fs-fin-02", "os": "Win 2022"})
    response = merge(api, world, "HO-002", "HO-001", resolutions={"name": "survivor", "os": "both"})
    assert response.status_code == 201, response.text
    attrs = response.json()["survivor"]["attributes"]
    assert attrs["os"] == "Windows Server 2019; Win 2022"

    response = merge(api, world, "IP-002", "IP-001", resolutions={"address": "absorbed"})
    assert response.json()["survivor"]["name"] == "10.20.4.12"
    assert response.json()["survivor"]["code"] == "IP-001"


def test_gaps_are_filled_from_the_absorbed_record(api: Api, world: str) -> None:
    create(api, world, {"kind": "host", "name": "a-host"})
    create(api, world, {"kind": "host", "name": "a-host-2", "os": "Linux", "host_type": "cloud"})
    response = merge(api, world, "HO-003", "HO-002", resolutions={"name": "survivor"})
    attrs = response.json()["survivor"]["attributes"]
    assert (attrs["os"], attrs["host_type"]) == ("Linux", "cloud")


def test_preview_lists_fields_and_what_moves(api: Api, world: str) -> None:
    link(api, world, {"type": "assigned-to", "source": "IP-002", "target": "HO-001"})
    link(
        api,
        world,
        {
            "type": "belongs-to",
            "source": "IP-002",
            "target": "NW-001",
            "citations": [{"evidence": "EV-001"}],
        },
    )
    preview = get(api, world, "/observations/IP-002/merge-preview?into=IP-001").json()
    assert preview["survivor"]["code"] == "IP-001"
    assert preview["absorbed"]["code"] == "IP-002"
    [address] = [f for f in preview["fields"] if f["field"] == "address"]
    assert address == {
        "field": "address",
        "survivor": "10.20.4.11",
        "absorbed": "10.20.4.12",
        "state": "conflict",
    }
    moves = {m["name"]: m["count"] for m in preview["moves"]}
    assert moves == {"relationships": 2, "citations": 1, "events": 0}


@pytest.mark.parametrize(
    ("absorbed", "into", "status"),
    [("IP-001", "IP-001", 422), ("IP-001", "HO-001", 422), ("IP-001", "IP-099", 422)],
)
def test_invalid_pairs(api: Api, world: str, absorbed: str, into: str, status: int) -> None:
    assert (
        merge(api, world, absorbed, into, resolutions={"address": "survivor"}).status_code == status
    )


def test_a_merge_needs_a_supporting_citation(api: Api, world: str) -> None:
    res = {"address": "survivor"}
    assert merge(api, world, "IP-002", "IP-001", resolutions=res, citations=[]).status_code == 422
    refutes = [{"evidence": "EV-001", "stance": "refutes"}]
    assert (
        merge(api, world, "IP-002", "IP-001", resolutions=res, citations=refutes).status_code == 422
    )
    unknown = [{"evidence": "EV-077"}]
    assert (
        merge(api, world, "IP-002", "IP-001", resolutions=res, citations=unknown).status_code == 422
    )
    assert get(api, world, "/observations/IP-002").json()["merged_into"] is None


def test_viewer_cannot_merge_and_tombstone_cannot_be_merged_again(api: Api, world: str) -> None:
    res = {"address": "survivor"}
    assert (
        merge(api, world, "IP-002", "IP-001", resolutions=res, user="r.lindqvist").status_code
        == 403
    )
    assert merge(api, world, "IP-002", "IP-001", resolutions=res).status_code == 201
    assert merge(api, world, "IP-002", "IP-001", resolutions=res).status_code == 404
    edit = api.as_("m.arden").patch(
        f"/api/incidents/{world}/observations/IP-002", json={"address": "10.9.9.9"}
    )
    assert edit.status_code == 409


def test_unmerge_restores_everything(api: Api, world: str) -> None:
    _, moved = link(
        api,
        world,
        {
            "type": "belongs-to",
            "source": "IP-002",
            "target": "NW-001",
            "citations": [{"evidence": "EV-001"}],
        },
    )
    _, between = link(api, world, {"type": "related-to", "source": "IP-002", "target": "IP-001"})
    link(api, world, {"type": "assigned-to", "source": "IP-001", "target": "HO-001"})
    merged = merge(api, world, "IP-002", "IP-001", resolutions={"address": "absorbed"}).json()
    assert get(api, world, "/observations/IP-001").json()["name"] == "10.20.4.12"

    listing = get(api, world, "/observations/IP-001/merges").json()
    [entry] = listing
    assert (entry["absorbed"], entry["survivor"], entry["reversed"]) == ("IP-002", "IP-001", False)

    response = api.as_("m.arden").post(f"/api/incidents/{world}/merges/{entry['id']}/reverse")
    assert response.status_code == 200, response.text

    codes = [o["code"] for o in get(api, world, "/observations").json()]
    assert "IP-002" in codes
    assert get(api, world, "/observations/IP-002").json()["merged_into"] is None
    assert get(api, world, "/observations/IP-001").json()["name"] == "10.20.4.11"
    ip2 = get(api, world, "/observations/IP-002").json()
    assert [r["code"] for r in ip2["outgoing"]] == sorted([moved["code"], between["code"]])
    assert len(ip2["outgoing"][0]["citations"]) == 1
    ip1 = get(api, world, "/observations/IP-001").json()
    assert [r["type"] for r in ip1["outgoing"]] == ["assigned-to"]
    assert merged["duplicate_of"]["code"] not in [r["code"] for r in ip2["outgoing"]]
    assert get(api, world, f"/relationships/{merged['duplicate_of']['code']}").status_code == 404
    assert get(api, world, "/observations/IP-001/merges").json()[0]["reversed"] is True


def test_reverse_twice_conflicts_and_pair_can_merge_again(api: Api, world: str) -> None:
    merge(api, world, "IP-002", "IP-001", resolutions={"address": "survivor"})
    [entry] = get(api, world, "/observations/IP-002/merges").json()
    url = f"/api/incidents/{world}/merges/{entry['id']}/reverse"
    assert api.as_("m.arden").post(url).status_code == 200
    assert api.as_("m.arden").post(url).status_code == 409
    assert (
        merge(api, world, "IP-002", "IP-001", resolutions={"address": "survivor"}).status_code
        == 201
    )


def test_unmerge_refused_when_the_absorbed_key_was_taken(api: Api, world: str) -> None:
    merge(api, world, "IP-002", "IP-001", resolutions={"address": "survivor"})
    create(api, world, {"kind": "ip_address", "address": "10.20.4.12"})
    [entry] = get(api, world, "/observations/IP-002/merges").json()
    response = api.as_("m.arden").post(f"/api/incidents/{world}/merges/{entry['id']}/reverse")
    assert response.status_code == 409


def test_merge_and_unmerge_are_audited(api: Api, world: str) -> None:
    merge(api, world, "IP-002", "IP-001", resolutions={"address": "survivor"})
    [entry] = get(api, world, "/observations/IP-002/merges").json()
    api.as_("m.arden").post(f"/api/incidents/{world}/merges/{entry['id']}/reverse")
    audit = get(api, world, "/audit").json()
    merges = [e for e in audit if e["entity_type"] == "observation_merge"]
    assert [e["action"] for e in merges] == ["update", "create"]
    assert all(e["author"] == "m.arden" for e in merges)
    tomb = [
        e
        for e in audit
        if e["entity_type"] == "observation" and (e["after"] or {}).get("code") == "IP-002"
    ]
    assert len(tomb) == 3


def _hosts_with_services(api: Api, world: str) -> None:
    create(api, world, {**HOST, "name": "fs-fin-02"})
    create(api, world, {"kind": "service", "protocol": "tcp", "port": 445, "host": "HO-002"})
    create(api, world, {"kind": "file", "path": "C:\\tools\\a.exe", "host": "HO-002"})


def test_host_merge_redirects_services_and_files_and_unmerge_undoes_it(
    api: Api, world: str
) -> None:
    _hosts_with_services(api, world)
    res = {"name": "survivor"}
    response = merge(api, world, "HO-002", "HO-001", resolutions=res)
    assert response.status_code == 201, response.text
    assert {m["name"]: m["count"] for m in response.json()["moves"]}["references"] == 2

    service = get(api, world, "/observations/SV-001").json()
    file = get(api, world, "/observations/FI-001").json()
    assert service["attributes"]["host"] == "HO-001"
    assert file["attributes"]["host"] == "HO-001"
    edit = api.as_("m.arden").patch(
        f"/api/incidents/{world}/observations/SV-001", json={"product": "smb"}
    )
    assert edit.status_code == 200, edit.text

    [entry] = get(api, world, "/observations/HO-001/merges").json()
    assert (
        api.as_("m.arden").post(f"/api/incidents/{world}/merges/{entry['id']}/reverse").status_code
        == 200
    )
    assert get(api, world, "/observations/SV-001").json()["attributes"]["host"] == "HO-002"
    assert get(api, world, "/observations/FI-001").json()["attributes"]["host"] == "HO-002"
    again = api.as_("m.arden").post(
        f"/api/incidents/{world}/observations",
        json={"kind": "service", "protocol": "tcp", "port": 445, "host": "HO-002"},
    )
    assert again.status_code == 409


def test_host_merge_refused_when_a_redirected_service_would_duplicate_one(
    api: Api, world: str
) -> None:
    _hosts_with_services(api, world)
    create(api, world, {"kind": "service", "protocol": "tcp", "port": 445, "host": "HO-001"})
    response = merge(api, world, "HO-002", "HO-001", resolutions={"name": "survivor"})
    assert response.status_code == 409
    assert "SV-" in response.text
    assert get(api, world, "/observations/HO-002").json()["merged_into"] is None
    assert get(api, world, "/observations/SV-001").json()["attributes"]["host"] == "HO-002"
