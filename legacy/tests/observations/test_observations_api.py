import pytest
from observations_support import HOST, create
from support import Api


def test_each_kind_gets_its_own_code_sequence_and_a_normalised_natural_key(
    api: Api, incident: str
) -> None:
    host = create(api, incident, HOST)
    ip = create(api, incident, {"kind": "ip_address", "address": "2001:DB8::0001"})
    dn = create(api, incident, {"kind": "domain_name", "name": "Files.Example.COM."})
    nw = create(api, incident, {"kind": "network", "cidr": "10.20.4.9/24"})
    sv = create(
        api,
        incident,
        {"kind": "service", "protocol": "tcp", "port": 445, "product": "smb", "host": "HO-001"},
    )
    fi = create(
        api,
        incident,
        {"kind": "file", "name": "rclone.exe", "sha256": "AB" * 32, "host": "HO-001"},
    )

    assert [o["code"] for o in (host, ip, dn, nw, sv, fi)] == [
        "HO-001",
        "IP-001",
        "DN-001",
        "NW-001",
        "SV-001",
        "FI-001",
    ]
    assert ip["name"] == "2001:db8::1"
    assert dn["name"] == "files.example.com"
    assert nw["name"] == "10.20.4.0/24"
    assert sv["name"] == "445/tcp"
    assert sv["attributes"]["host"] == "HO-001"
    assert fi["attributes"]["sha256"] == "ab" * 32
    assert host["created_by"] == "m.arden"


def test_natural_keys_are_unique_within_an_incident_but_not_across(api: Api, incident: str) -> None:
    create(api, incident, HOST)
    dup = api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations", json={**HOST, "name": "FS-FIN-01"}
    )
    assert dup.status_code == 409
    assert "HO-001" in dup.json()["detail"]

    other = api.as_("j.okafor").post("/api/incidents", json={"title": "Second", "members": []})
    assert other.status_code == 201
    again = api.as_("j.okafor").post(
        f"/api/incidents/{other.json()['code']}/observations", json=HOST
    )
    assert again.status_code == 201
    assert again.json()["code"] == "HO-001"


def test_the_same_service_port_on_two_hosts_is_two_services(api: Api, incident: str) -> None:
    create(api, incident, HOST)
    create(api, incident, {"kind": "host", "name": "vpn-gw-01"})
    a = create(api, incident, {"kind": "service", "protocol": "tcp", "port": 445, "host": "HO-001"})
    b = create(api, incident, {"kind": "service", "protocol": "tcp", "port": 445, "host": "HO-002"})
    assert a["code"] != b["code"]


@pytest.mark.parametrize(
    "body",
    [
        {"kind": "ip_address", "address": "10.0.0.0/8"},
        {"kind": "ip_address", "address": "999.1.1.1"},
        {"kind": "network", "cidr": "nope"},
        {"kind": "domain_name", "name": "not a domain"},
        {"kind": "service", "protocol": "tcp", "port": 0},
        {"kind": "service", "protocol": "icmp", "port": 80},
        {"kind": "service", "protocol": "tcp", "port": 80, "host": "HO-099"},
        {"kind": "file", "name": "orphan.exe"},
        {"kind": "file", "sha256": "xyz"},
        {"kind": "mystery", "name": "x"},
    ],
)
def test_invalid_observations_are_rejected(
    api: Api, incident: str, body: dict[str, object]
) -> None:
    response = api.as_("m.arden").post(f"/api/incidents/{incident}/observations", json=body)
    assert response.status_code == 422


def test_service_host_must_be_a_host(api: Api, incident: str) -> None:
    create(api, incident, {"kind": "ip_address", "address": "10.0.0.1"})
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations",
        json={"kind": "service", "protocol": "tcp", "port": 22, "host": "IP-001"},
    )
    assert response.status_code == 422


def test_list_filters_by_kind_and_search_and_get_returns_detail(api: Api, incident: str) -> None:
    create(api, incident, HOST)
    create(api, incident, {"kind": "ip_address", "address": "185.220.101.47"})

    base = f"/api/incidents/{incident}/observations"
    viewer = api.as_("r.lindqvist")
    assert [o["code"] for o in viewer.get(base).json()] == ["HO-001", "IP-001"]
    assert [o["code"] for o in viewer.get(base, params={"kind": "ip_address"}).json()] == ["IP-001"]
    assert [o["code"] for o in viewer.get(base, params={"q": "fin-01"}).json()] == ["HO-001"]
    assert viewer.get(f"{base}/HO-001").json()["attributes"]["os"] == "Windows Server 2019"
    assert viewer.get(f"{base}/HO-404").status_code == 404


def test_roles_and_membership_gate_observations(api: Api, incident: str) -> None:
    base = f"/api/incidents/{incident}/observations"
    assert api.as_("r.lindqvist").post(base, json=HOST).status_code == 403
    assert api.as_("k.mensah").get(base).status_code == 404
    assert api.as_("k.mensah", admin=True).get(base).status_code == 404


def test_editing_changes_attributes_and_rechecks_the_natural_key(api: Api, incident: str) -> None:
    create(api, incident, HOST)
    create(api, incident, {"kind": "host", "name": "vpn-gw-01"})
    base = f"/api/incidents/{incident}/observations"
    ok = api.as_("m.arden").patch(f"{base}/HO-001", json={"os": "Windows Server 2022"})
    assert ok.status_code == 200
    assert ok.json()["attributes"]["os"] == "Windows Server 2022"
    assert ok.json()["attributes"]["name"] == "fs-fin-01"
    clash = api.as_("m.arden").patch(f"{base}/HO-001", json={"name": "vpn-gw-01"})
    assert clash.status_code == 409
    wrong = api.as_("m.arden").patch(f"{base}/HO-001", json={"port": 22})
    assert wrong.status_code == 422
    history = api.as_("m.arden").get(f"/api/incidents/{incident}/audit").json()
    assert any(e["entity_type"] == "observation" and e["action"] == "update" for e in history)
