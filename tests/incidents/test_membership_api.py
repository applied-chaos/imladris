import pytest
from support import Api

from imladris.server.features.incidents import api as incident_api


@pytest.fixture
def incident(api: Api) -> str:
    """INC-0001, led by j.okafor, with m.arden as Analyst and r.lindqvist as Viewer."""
    api.sign_in("m.arden", "r.lindqvist", "s.patel", "k.mensah")
    response = api.as_("j.okafor").post(
        "/api/incidents",
        json={
            "title": "Finance file-server intrusion",
            "members": [
                {"username": "m.arden", "role": "analyst"},
                {"username": "r.lindqvist", "role": "viewer"},
            ],
        },
    )
    assert response.status_code == 201
    code: str = response.json()["code"]
    return code


def roles(api: Api, code: str) -> dict[str, str]:
    members = api.as_("j.okafor").get(f"/api/incidents/{code}/members").json()
    return {m["username"]: m["role"] for m in members}


def test_initial_members_are_added_with_their_roles(api: Api, incident: str) -> None:
    assert roles(api, incident) == {
        "j.okafor": "lead",
        "m.arden": "analyst",
        "r.lindqvist": "viewer",
    }


def test_incident_list_shows_only_incidents_you_are_a_member_of(api: Api, incident: str) -> None:
    api.as_("s.patel").post("/api/incidents", json={"title": "Payroll phishing wave"})

    mine = api.as_("m.arden").get("/api/incidents").json()

    assert [(i["code"], i["your_role"], i["counts"]["members"]) for i in mine] == [
        (incident, "analyst", 3)
    ]


def test_admin_has_no_automatic_access_to_any_incident(api: Api, incident: str) -> None:
    admin = api.as_("k.mensah", admin=True)

    assert admin.get("/api/incidents").json() == []
    assert admin.get(f"/api/incidents/{incident}").status_code == 404
    assert admin.get(f"/api/incidents/{incident}/members").status_code == 404
    assert admin.get(f"/api/incidents/{incident}/audit").status_code == 404


def test_admin_added_as_a_member_gets_that_role(api: Api, incident: str) -> None:
    api.as_("j.okafor").post(
        f"/api/incidents/{incident}/members", json={"username": "k.mensah", "role": "viewer"}
    )

    got = api.as_("k.mensah", admin=True).get(f"/api/incidents/{incident}")

    assert got.status_code == 200
    assert got.json()["your_role"] == "viewer"


def test_non_members_cannot_tell_an_incident_exists(api: Api, incident: str) -> None:
    outsider = api.as_("s.patel")

    assert outsider.get(f"/api/incidents/{incident}").status_code == 404
    assert outsider.get("/api/incidents/INC-9999").status_code == 404


def test_lead_adds_a_member_as_viewer_analyst_or_lead(api: Api, incident: str) -> None:
    response = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/members", json={"username": "s.patel", "role": "lead"}
    )

    assert response.status_code == 201
    assert roles(api, incident)["s.patel"] == "lead"
    entry = next(m for m in response.json() if m["username"] == "s.patel")
    assert entry["added_by"] == "j.okafor"


@pytest.mark.parametrize("who", ["m.arden", "r.lindqvist"])
def test_only_a_lead_manages_membership(api: Api, incident: str, who: str) -> None:
    client = api.as_(who)

    assert client.get(f"/api/incidents/{incident}/members").status_code == 200
    add = client.post(
        f"/api/incidents/{incident}/members", json={"username": "s.patel", "role": "viewer"}
    )
    change = client.patch(f"/api/incidents/{incident}/members/m.arden", json={"role": "lead"})
    remove = client.delete(f"/api/incidents/{incident}/members/r.lindqvist")

    assert (add.status_code, change.status_code, remove.status_code) == (403, 403, 403)


def test_adding_someone_who_has_never_signed_in_is_refused(api: Api, incident: str) -> None:
    response = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/members", json={"username": "nobody", "role": "viewer"}
    )

    assert response.status_code == 422
    assert response.json()["detail"] == "No one called nobody has signed in yet"


def test_adding_an_existing_member_again_is_a_conflict(api: Api, incident: str) -> None:
    response = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/members", json={"username": "m.arden", "role": "viewer"}
    )

    assert response.status_code == 409


def test_lead_changes_a_members_role(api: Api, incident: str) -> None:
    response = api.as_("j.okafor").patch(
        f"/api/incidents/{incident}/members/r.lindqvist", json={"role": "analyst"}
    )

    assert response.status_code == 200
    assert roles(api, incident)["r.lindqvist"] == "analyst"


def test_last_lead_cannot_be_demoted_or_removed(api: Api, incident: str) -> None:
    lead = api.as_("j.okafor")

    demote = lead.patch(f"/api/incidents/{incident}/members/j.okafor", json={"role": "analyst"})
    remove = lead.delete(f"/api/incidents/{incident}/members/j.okafor")

    assert (demote.status_code, remove.status_code) == (409, 409)
    assert demote.json()["detail"] == "Last Lead. Make another member Lead first."
    assert roles(api, incident)["j.okafor"] == "lead"


def test_a_lead_can_step_down_once_another_member_is_lead(api: Api, incident: str) -> None:
    lead = api.as_("j.okafor")
    lead.patch(f"/api/incidents/{incident}/members/m.arden", json={"role": "lead"})

    response = lead.patch(f"/api/incidents/{incident}/members/j.okafor", json={"role": "analyst"})

    assert response.status_code == 200
    assert roles(api, incident)["j.okafor"] == "analyst"


def test_removed_member_loses_access(api: Api, incident: str) -> None:
    response = api.as_("j.okafor").delete(f"/api/incidents/{incident}/members/m.arden")

    assert response.status_code == 204
    assert "m.arden" not in roles(api, incident)
    assert api.as_("m.arden").get(f"/api/incidents/{incident}").status_code == 404


def test_removed_member_can_be_added_back(api: Api, incident: str) -> None:
    lead = api.as_("j.okafor")
    lead.delete(f"/api/incidents/{incident}/members/m.arden")

    response = lead.post(
        f"/api/incidents/{incident}/members", json={"username": "m.arden", "role": "viewer"}
    )

    assert response.status_code == 201
    assert roles(api, incident)["m.arden"] == "viewer"


def test_a_concurrent_duplicate_add_is_a_conflict_not_a_server_error(
    api: Api, incident: str, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.setattr(incident_api, "_memberships", lambda session, incident: [])

    response = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/members", json={"username": "m.arden", "role": "viewer"}
    )

    assert response.status_code == 409
