from evidence_support import upload
from observations_support import HOST, create
from reference_data_support import load
from retention_support import close, expire, incident_id, purge, rows_left
from support import Api


def test_purge_removes_verdicts_and_reference_links(
    api: Api, incident: str, database_url: str
) -> None:
    load(api)
    create(api, incident, HOST)
    fi = create(
        api, incident, {"kind": "file", "name": "r.exe", "sha256": "5e" * 32, "host": "HO-001"}
    )
    ev = str(upload(api, incident)["code"])
    r = api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations/{fi['code']}/verdicts",
        json={"verdict": "malicious", "confidence": 85, "citations": [{"evidence": ev}]},
    )
    assert r.status_code == 201, r.text
    ta = create(api, incident, {"kind": "threat_actor", "name": "Grey"})
    r = api.as_("m.arden").post(
        f"/api/incidents/{incident}/reference-links",
        json={
            "type": "attributed-to",
            "source": ta["code"],
            "reference": "REF-IS-01",
            "citations": [{"evidence": ev}],
        },
    )
    assert r.status_code == 201, r.text
    iid = incident_id(database_url, incident)
    before = rows_left(database_url, iid)
    assert {"verdict", "reference_link"} <= set(before)
    close(api, incident)
    expire(database_url, incident)
    preview = (
        api.as_("k.mensah", admin=True)
        .get(f"/api/admin/retention/incidents/{incident}/purge")
        .json()
    )
    counts = {c["label"]: c["count"] for c in preview["case_data"]}
    assert (counts["Verdicts"], counts["Reference Data links"]) == (1, 1)
    assert purge(api, incident).status_code == 200
    assert rows_left(database_url, iid) == {}
