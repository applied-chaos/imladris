from support import Api


def test_creator_of_an_incident_becomes_its_lead(api: Api) -> None:
    client = api.as_("j.okafor")

    created = client.post(
        "/api/incidents",
        json={"title": "Finance file-server intrusion", "summary": "Reported by the SOC"},
    )

    assert created.status_code == 201
    body = created.json()
    assert body["code"] == "INC-0001"
    assert body["title"] == "Finance file-server intrusion"
    assert body["status"] == "open"
    assert body["your_role"] == "lead"

    members = client.get(f"/api/incidents/{body['code']}/members").json()
    assert [(m["username"], m["role"], m["added_by"]) for m in members] == [
        ("j.okafor", "lead", "j.okafor")
    ]
