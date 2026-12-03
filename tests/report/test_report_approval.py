import httpx2
from findings_support import cite, finding
from report_support import preview, scenario
from restricted_support import restricted_evidence
from retention_support import close
from support import Api


def approve(api: Api, incident: str, user: str = "j.okafor") -> httpx2.Response:
    return api.as_(user).post(f"/api/incidents/{incident}/report/approve")


def test_a_lead_approves_the_report_as_it_stands(api: Api, incident: str) -> None:
    scenario(api, incident)
    assert preview(api, incident)["version"]["label"] == "draft 1"

    response = approve(api, incident)

    assert response.status_code == 200, response.text
    version = preview(api, incident)["version"]
    assert version["label"] == "approved v1"
    assert version["approved_by"] == "j.okafor"


def test_only_a_lead_can_approve(api: Api, incident: str) -> None:
    scenario(api, incident)

    assert approve(api, incident, "m.arden").status_code == 403
    assert approve(api, incident, "r.lindqvist").status_code == 403
    assert preview(api, incident)["version"]["approved"] is False


def test_approving_twice_is_the_same_approval(api: Api, incident: str) -> None:
    scenario(api, incident)

    first = approve(api, incident).json()
    second = approve(api, incident).json()

    assert first == second
    assert preview(api, incident)["version"]["label"] == "approved v1"


def test_a_change_after_approval_makes_a_new_draft(api: Api, incident: str) -> None:
    scenario(api, incident)
    approve(api, incident)
    finding(api, incident, "A second supported claim")
    cite(api, incident, "FD-004", "EV-001")

    version = preview(api, incident)["version"]

    assert version["label"] == "draft 2"
    assert version["approved"] is False
    assert approve(api, incident).status_code == 200
    assert preview(api, incident)["version"]["label"] == "approved v2"


def test_restricted_evidence_shows_code_and_hash_only_to_everyone(api: Api, incident: str) -> None:
    scenario(api, incident)
    code, sha = restricted_evidence(api, incident, named=["j.okafor"])
    finding(api, incident, "Memory held a second implant")
    cite(api, incident, "FD-004", code, locator="offset 0x1f", excerpt="secret excerpt")

    for user in ("j.okafor", "m.arden"):
        report = preview(api, incident, user)
        note = next(n for n in report["footnotes"] if n["evidence"] == code)
        assert note["restricted"] is True
        assert note["sha256"] == sha
        assert (note["title"], note["locator"], note["excerpt"]) == ("", "", "")


def test_the_final_report_can_be_approved_after_the_incident_closes(
    api: Api, incident: str
) -> None:
    scenario(api, incident)
    close(api, incident)

    response = approve(api, incident)

    assert response.status_code == 200, response.text
    assert preview(api, incident)["version"]["approved_by"] == "j.okafor"
