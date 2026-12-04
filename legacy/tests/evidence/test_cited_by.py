from evidence_support import upload
from findings_support import finding
from observations_support import HOST, create, evidence
from support import Api


def test_evidence_lists_what_cites_it_and_can_be_cited_from_the_evidence(
    api: Api, incident: str
) -> None:
    create(api, incident, HOST)
    create(api, incident, {"kind": "ip_address", "address": "10.0.0.9"})
    ev = evidence(api, incident)
    base = f"/api/incidents/{incident}"
    rel = api.as_("m.arden").post(
        f"{base}/relationships",
        json={"type": "communicates-with", "source": "HO-001", "target": "IP-001"},
    )
    fd = finding(api, incident)["code"]

    listing = api.as_("r.lindqvist").get(f"{base}/evidence").json()
    assert listing[0]["cited_by"] == 0

    for claim, stance in ((rel.json()["code"], "supports"), (fd, "refutes")):
        done = api.as_("m.arden").post(
            f"{base}/evidence/{ev}/cite",
            json={"claim": claim, "stance": stance, "locator": "lines 1-2"},
        )
        assert done.status_code == 201, done.text

    rows = api.as_("r.lindqvist").get(f"{base}/evidence/{ev}/cited-by").json()
    assert [(r["claim"], r["claim_type"], r["stance"], r["review_state"]) for r in rows] == [
        ("RL-001", "relationship", "supports", "accepted"),
        (fd, "finding", "refutes", "accepted"),
    ]
    assert rows[0]["summary"] == "fs-fin-01 communicates-with 10.0.0.9"
    assert api.as_("r.lindqvist").get(f"{base}/evidence").json()[0]["cited_by"] == 2
    assert api.as_("r.lindqvist").get(f"{base}/evidence/{ev}").json()["cited_by"] == 2


def test_cite_checks_the_claim_the_role_and_restriction(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    base = f"/api/incidents/{incident}"
    fd = finding(api, incident)["code"]
    unknown = api.as_("m.arden").post(f"{base}/evidence/{ev}/cite", json={"claim": "FD-099"})
    assert unknown.status_code == 422
    viewer = api.as_("r.lindqvist").post(f"{base}/evidence/{ev}/cite", json={"claim": fd})
    assert viewer.status_code == 403

    upload(api, incident, user="m.arden", restricted_to="m.arden")
    restricted = api.as_("j.okafor").post(f"{base}/evidence/EV-002/cite", json={"claim": fd})
    assert restricted.status_code == 403
    assert api.as_("j.okafor").get(f"{base}/evidence/EV-002/cited-by").status_code == 403
    named = api.as_("m.arden").post(f"{base}/evidence/EV-002/cite", json={"claim": fd})
    assert named.status_code == 201
    other = api.as_("j.okafor").get(f"{base}/evidence").json()
    assert next(e for e in other if e["code"] == "EV-002")["cited_by"] == 1
