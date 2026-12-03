from evidence_support import upload
from findings_support import cite, evidence, finding, get, relationship
from support import Api


def test_finding_citing_evidence_is_supported(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    fd = finding(api, incident, confidence=85, citations=[{"target": ev, "locator": "lines 1-2"}])

    assert fd["code"] == "FD-001"
    assert fd["confidence_label"] == "high"
    assert fd["supported"] is True
    assert fd["state"] == "supported"
    [c] = fd["citations"]
    assert (c["target"], c["kind"], c["stance"], c["locator"]) == (
        ev,
        "evidence",
        "supports",
        "lines 1-2",
    )
    assert fd["support"]["tree"]["children"][0]["end"] == "evidence"


def test_finding_without_citations_is_unsupported_and_flagged(api: Api, incident: str) -> None:
    fd = finding(api, incident)

    assert fd["supported"] is False
    assert fd["state"] == "unsupported"
    assert fd["problems"] == ["no_evidence"]
    assert "cites nothing" in fd["why"]
    assert get(api, incident, "FD-001")["support"]["problems"][0]["path"] == ["FD-001"]


def test_chain_through_relationship_and_finding_ends_in_evidence(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    rl = relationship(api, incident, cites=ev)
    base = finding(api, incident, "Password spray", citations=[{"target": ev}])
    top = finding(
        api,
        incident,
        "Access via svc_backup",
        citations=[{"target": rl}, {"target": base["code"]}],
    )

    assert top["supported"] is True
    kinds = {c["kind"] for c in top["citations"]}
    assert kinds == {"relationship", "finding"}
    rl_cite = next(c for c in top["citations"] if c["kind"] == "relationship")
    assert rl_cite["note"] == f"cites {ev}"
    assert get(api, incident, base["code"])["cited_by"] == [
        {"code": top["code"], "statement": "Access via svc_backup", "stance": "supports"}
    ]


def test_relationship_without_evidence_leaves_the_finding_unsupported(
    api: Api, incident: str
) -> None:
    rl = relationship(api, incident)
    fd = finding(api, incident, citations=[{"target": rl}])

    assert fd["supported"] is False
    [problem] = fd["support"]["problems"]
    assert problem["kind"] == "no_evidence"
    assert problem["path"] == ["FD-001", rl]


def test_one_broken_chain_makes_the_whole_finding_unsupported(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    rl = relationship(api, incident)
    fd = finding(api, incident, citations=[{"target": ev}, {"target": rl}])

    assert fd["supported"] is False
    assert fd["support"]["counted_links"] == 2


def test_cycle_is_flagged(api: Api, incident: str) -> None:
    a = finding(api, incident, "A")
    b = finding(api, incident, "B", citations=[{"target": a["code"]}])
    cite(api, incident, a["code"], b["code"])

    for code in (a["code"], b["code"]):
        fd = get(api, incident, code)
        assert fd["supported"] is False
        assert "cycle" in fd["problems"]
    assert get(api, incident, "FD-001")["support"]["problems"][0]["path"] == [
        "FD-001",
        "FD-002",
        "FD-001",
    ]


def test_a_finding_cannot_cite_itself(api: Api, incident: str) -> None:
    fd = finding(api, incident)
    r = api.as_("m.arden").post(
        f"/api/incidents/{incident}/findings/{fd['code']}/citations", json={"target": fd["code"]}
    )
    assert r.status_code == 422


def test_refuting_citation_is_shown_but_does_not_break_support(api: Api, incident: str) -> None:
    good = [
        evidence(api, incident, b"a"),
        evidence(api, incident, b"b"),
        evidence(api, incident, b"c"),
    ]
    bad = evidence(api, incident, b"d")
    fd = finding(api, incident, citations=[{"target": e} for e in good])
    cite(api, incident, fd["code"], bad, stance="refutes")

    fd = get(api, incident, fd["code"])
    assert fd["supported"] is True
    assert fd["state"] == "supported"
    assert [r["code"] for r in fd["support"]["refuted_by"]] == [bad]


def test_finding_outweighed_by_refutation_is_refuted(api: Api, incident: str) -> None:
    ok, bad = evidence(api, incident, b"a"), evidence(api, incident, b"b")
    fd = finding(api, incident, citations=[{"target": ok}, {"target": bad, "stance": "refutes"}])

    assert fd["state"] == "refuted"
    assert fd["supported"] is True
    listing = api.as_("m.arden").get(f"/api/incidents/{incident}/findings").json()
    assert listing["counts"] == {
        "all": 1,
        "supported": 0,
        "unsupported": 0,
        "refuted": 1,
        "cycle": 0,
    }


def test_unsupported_list_per_incident(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    finding(api, incident, "Backed", citations=[{"target": ev}])
    finding(api, incident, "Bare")
    a = finding(api, incident, "Loop A")
    b = finding(api, incident, "Loop B", citations=[{"target": a["code"]}])
    cite(api, incident, a["code"], b["code"])

    r = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/findings?support=unsupported")
    body = r.json()
    assert sorted(i["statement"] for i in body["items"]) == ["Bare", "Loop A", "Loop B"]
    assert body["counts"] == {"all": 4, "supported": 1, "unsupported": 3, "refuted": 0, "cycle": 2}
    cycles = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/findings?support=cycle").json()
    assert len(cycles["items"]) == 2


def test_citations_are_incident_scoped(api: Api, incident: str) -> None:
    other = (
        api.as_("j.okafor")
        .post(
            "/api/incidents",
            json={"title": "Other", "members": [{"username": "m.arden", "role": "analyst"}]},
        )
        .json()["code"]
    )
    foreign = evidence(api, other)
    fd = finding(api, incident)
    r = api.as_("m.arden").post(
        f"/api/incidents/{incident}/findings/{fd['code']}/citations", json={"target": foreign}
    )
    assert r.status_code == 422


def test_duplicate_finding_or_relationship_citation_is_refused(api: Api, incident: str) -> None:
    rl = relationship(api, incident)
    fd = finding(api, incident, citations=[{"target": rl}])
    r = api.as_("m.arden").post(
        f"/api/incidents/{incident}/findings/{fd['code']}/citations", json={"target": rl}
    )
    assert r.status_code == 409


def test_roles_viewer_reads_analyst_writes_non_member_sees_nothing(api: Api, incident: str) -> None:
    fd = finding(api, incident)
    base = f"/api/incidents/{incident}/findings"
    assert api.as_("r.lindqvist").get(f"{base}/{fd['code']}").status_code == 200
    assert api.as_("r.lindqvist").post(base, json={"statement": "x"}).status_code == 403
    assert api.as_("k.mensah").get(base).status_code == 404
    assert api.as_("j.okafor").get(base).status_code == 200


def test_edit_and_uncite_and_delete(api: Api, incident: str) -> None:
    ev = evidence(api, incident)
    rl = relationship(api, incident)
    fd = finding(api, incident, confidence=50, citations=[{"target": ev}, {"target": rl}])
    base = f"/api/incidents/{incident}/findings/{fd['code']}"
    me = api.as_("m.arden")

    edited = me.patch(base, json={"statement": "Better", "confidence": None}).json()
    assert edited["statement"] == "Better"
    assert edited["confidence"] is None
    assert me.patch(base, json={"statement": None}).status_code == 422

    for c in edited["citations"]:
        assert me.delete(f"{base}/citations/{c['id']}").status_code == 204
    assert get(api, incident, fd["code"])["citations"] == []

    other = finding(api, incident, "Other", citations=[{"target": fd["code"]}])
    assert me.delete(base).status_code == 409
    assert me.delete(f"/api/incidents/{incident}/findings/{other['code']}").status_code == 204
    assert me.delete(base).status_code == 204
    assert me.get(base).status_code == 404


def test_history_and_updated_follow_changes(api: Api, incident: str) -> None:
    fd = finding(api, incident)
    cite(api, incident, fd["code"], evidence(api, incident))
    detail = get(api, incident, fd["code"])

    assert [(h["entity"], h["action"]) for h in detail["history"]] == [
        ("Citation", "create"),
        ("Finding", "create"),
    ]
    assert detail["updated_at"] == detail["history"][0]["occurred_at"]


def test_restricted_evidence_is_cited_by_code_only_for_others(api: Api, incident: str) -> None:
    secret = upload(api, incident, restricted_to="m.arden", title="Secret dump", content=b"secret")[
        "code"
    ]
    fd = finding(
        api, incident, citations=[{"target": secret, "locator": "row 4", "excerpt": "pw=hunter2"}]
    )
    assert fd["citations"][0]["label"] == "Secret dump"

    seen = get(api, incident, fd["code"], user="r.lindqvist")
    [c] = seen["citations"]
    assert c["restricted"] is True
    assert (c["label"], c["locator"], c["excerpt"]) == ("", "", "")
    assert c["target"] == secret
    assert "Secret dump" not in str(seen["support"])
    assert seen["supported"] is True


def test_findings_count_appears_in_the_incident_list(api: Api, incident: str) -> None:
    finding(api, incident)
    rows = api.as_("j.okafor").get("/api/incidents").json()
    assert rows[0]["counts"]["findings"] == 1


def test_confidence_outside_the_scale_is_refused(api: Api, incident: str) -> None:
    for bad in (-1, 101):
        response = api.as_("m.arden").post(
            f"/api/incidents/{incident}/findings", json={"statement": "x", "confidence": bad}
        )
        assert response.status_code == 422
