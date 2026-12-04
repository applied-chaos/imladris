from typing import Any

from merge_support import merge
from observations_support import HOST, create, evidence, link
from reference_data_support import load
from support import Api


def post(api: Api, incident: str, body: dict[str, Any], user: str = "m.arden") -> Any:
    return api.as_(user).post(f"/api/incidents/{incident}/observations", json=body)


def test_user_account_identity_and_threat_actor_get_their_own_codes(
    api: Api, incident: str
) -> None:
    ua = create(
        api,
        incident,
        {"kind": "user_account", "account_type": "windows-domain", "login": "CORP\\svc_backup"},
    )
    ident = create(
        api, incident, {"kind": "identity", "name": "Finance Ltd", "identity_class": "organization"}
    )
    ta = create(
        api,
        incident,
        {
            "kind": "threat_actor",
            "name": "Unidentified Threat Actor",
            "threat_actor_types": ["criminal", "criminal"],
        },
    )
    assert [o["code"] for o in (ua, ident, ta)] == ["UA-001", "ID-001", "TA-001"]
    assert ua["name"] == "CORP\\svc_backup"
    assert ident["attributes"]["identity_class"] == "organization"
    assert ta["attributes"]["threat_actor_types"] == ["criminal"]


def test_these_kinds_are_unique_by_natural_key(api: Api, incident: str) -> None:
    ua = {"kind": "user_account", "account_type": "unix", "login": "root"}
    create(api, incident, ua)
    dup = post(api, incident, {**ua, "login": "ROOT"})
    assert dup.status_code == 409
    assert "UA-001" in dup.json()["detail"]
    assert post(api, incident, {**ua, "account_type": "ssh"}).status_code == 201
    assert (
        post(
            api, incident, {"kind": "identity", "name": "x", "identity_class": "robot"}
        ).status_code
        == 422
    )
    assert (
        post(
            api, incident, {"kind": "threat_actor", "name": "x", "threat_actor_types": ["wizard"]}
        ).status_code
        == 422
    )


def test_identity_owns_a_user_account_which_logged_on_to_a_host(api: Api, incident: str) -> None:
    create(api, incident, HOST)
    create(
        api,
        incident,
        {"kind": "user_account", "account_type": "windows-domain", "login": "svc_backup"},
    )
    create(api, incident, {"kind": "identity", "name": "Backup service"})
    assert link(api, incident, {"type": "owns", "source": "ID-001", "target": "UA-001"})[0] == 201
    assert (
        link(api, incident, {"type": "logged-on-to", "source": "UA-001", "target": "HO-001"})[0]
        == 201
    )
    assert (
        link(api, incident, {"type": "logged-on-to", "source": "HO-001", "target": "UA-001"})[0]
        == 422
    )
    types = api.as_("m.arden").get(f"/api/incidents/{incident}/relationship-types").json()
    assert {"owns", "logged-on-to", "authenticated-as", "member-of", "affects"} <= {
        t["name"] for t in types
    }


def _world(api: Api, incident: str) -> None:
    load(api)
    create(api, incident, HOST)
    create(
        api,
        incident,
        {"kind": "service", "protocol": "tcp", "port": 445, "product": "smb", "host": "HO-001"},
    )


def test_an_exposure_links_a_service_to_a_vulnerability(api: Api, incident: str) -> None:
    _world(api, incident)
    ex = create(
        api,
        incident,
        {
            "kind": "exposure",
            "target": "SV-001",
            "vulnerability": "cve-2020-0796",
            "status": "confirmed",
            "confidence": 85,
        },
    )
    assert ex["code"] == "EX-001"
    assert ex["name"] == "CVE-2020-0796 on SV-001"
    assert ex["attributes"]["vulnerability"] == "CVE-2020-0796"
    assert ex["attributes"]["status"] == "confirmed"


def test_an_exposure_can_describe_a_weakness_instead(api: Api, incident: str) -> None:
    _world(api, incident)
    ex = create(
        api,
        incident,
        {
            "kind": "exposure",
            "target": "HO-001",
            "weakness": "SMB signing is off",
            "status": "suspected",
        },
    )
    assert ex["name"] == "SMB signing is off on HO-001"
    assert ex["attributes"]["vulnerability"] is None


def test_exposure_validation(api: Api, incident: str) -> None:
    _world(api, incident)
    create(api, incident, {"kind": "ip_address", "address": "10.0.0.1"})
    base = {
        "kind": "exposure",
        "target": "SV-001",
        "vulnerability": "CVE-2020-0796",
        "status": "confirmed",
    }
    assert post(api, incident, {**base, "target": "IP-001"}).status_code == 422
    assert post(api, incident, {**base, "target": "SV-099"}).status_code == 422
    assert post(api, incident, {**base, "vulnerability": "CVE-1999-0001"}).status_code == 422
    assert post(api, incident, {**base, "weakness": "both"}).status_code == 422
    neither = {k: v for k, v in base.items() if k != "vulnerability"}
    assert post(api, incident, neither).status_code == 422
    assert post(api, incident, {**base, "status": "maybe"}).status_code == 422


def test_a_duplicate_exposure_names_the_existing_one(api: Api, incident: str) -> None:
    _world(api, incident)
    body = {
        "kind": "exposure",
        "target": "SV-001",
        "vulnerability": "CVE-2020-0796",
        "status": "suspected",
    }
    create(api, incident, body)
    dup = post(api, incident, {**body, "status": "confirmed"})
    assert dup.status_code == 409
    assert "EX-001" in dup.json()["detail"]


def test_status_changes_through_edit_and_is_audited(api: Api, incident: str) -> None:
    _world(api, incident)
    create(
        api,
        incident,
        {
            "kind": "exposure",
            "target": "SV-001",
            "vulnerability": "CVE-2020-0796",
            "status": "suspected",
        },
    )
    edited = api.as_("m.arden").patch(
        f"/api/incidents/{incident}/observations/EX-001", json={"status": "remediated"}
    )
    assert edited.status_code == 200, edited.text
    assert edited.json()["attributes"]["status"] == "remediated"
    bad = api.as_("m.arden").patch(
        f"/api/incidents/{incident}/observations/EX-001", json={"login": "x"}
    )
    assert bad.status_code == 422


def test_citations_can_back_any_observation(api: Api, incident: str) -> None:
    _world(api, incident)
    ev = evidence(api, incident)
    create(
        api,
        incident,
        {
            "kind": "exposure",
            "target": "SV-001",
            "vulnerability": "CVE-2020-0796",
            "status": "confirmed",
        },
    )
    cited = api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations/EX-001/citations",
        json={"evidence": ev, "locator": "record 18842"},
    )
    assert cited.status_code == 201, cited.text
    detail = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/observations/EX-001").json()
    assert [c["evidence"] for c in detail["citations"]] == [ev]
    uncite = api.as_("m.arden").delete(
        f"/api/incidents/{incident}/observations/EX-001/citations/{cited.json()['id']}"
    )
    assert uncite.status_code == 204


def test_merging_a_service_redirects_its_exposures_and_unmerge_undoes_it(
    api: Api, incident: str
) -> None:
    _world(api, incident)
    create(
        api,
        incident,
        {"kind": "service", "protocol": "tcp", "port": 4450, "product": "smb", "host": "HO-001"},
    )
    create(
        api,
        incident,
        {
            "kind": "exposure",
            "target": "SV-002",
            "vulnerability": "CVE-2020-0796",
            "status": "confirmed",
        },
    )
    evidence(api, incident)
    preview = (
        api.as_("m.arden")
        .get(
            f"/api/incidents/{incident}/observations/SV-002/merge-preview",
            params={"into": "SV-001"},
        )
        .json()
    )
    assert {"name": "exposures", "label": "Exposures", "count": 1, "collisions": []} in preview[
        "moves"
    ]
    done = merge(api, incident, "SV-002", "SV-001", resolutions={"port": "survivor"})
    assert done.status_code == 201, done.text
    ex = api.as_("m.arden").get(f"/api/incidents/{incident}/observations/EX-001").json()
    assert ex["attributes"]["target"] == "SV-001"
    undone = api.as_("m.arden").post(
        f"/api/incidents/{incident}/merges/{done.json()['id']}/reverse"
    )
    assert undone.status_code == 200, undone.text
    ex = api.as_("m.arden").get(f"/api/incidents/{incident}/observations/EX-001").json()
    assert ex["attributes"]["target"] == "SV-002"
