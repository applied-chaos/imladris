from typing import Any

from evidence_support import upload
from findings_support import finding
from imports_support import bundle, comms, event, host, importer, ip, listing, load, send
from merge_support import merge
from support import Api


def base(api: Api, incident: str) -> tuple[dict[str, Any], str]:
    ev = str(upload(api, incident, content=b"a\nb\n")["code"])
    body = bundle(
        host(),
        ip(),
        {**comms(), "citations": [{"evidence": ev}]},
        event(citations=[{"evidence": ev}]),
    )
    return load(api, incident, body), ev


def roll_back(api: Api, incident: str, code: str, user: str = "j.okafor", confirm: str = "") -> Any:
    return api.as_(user).post(
        f"/api/incidents/{incident}/imports/{code}/rollback", json={"confirm": confirm or code}
    )


def test_rollback_tombstones_everything_the_import_created_as_a_unit(
    api: Api, incident: str
) -> None:
    result, _ = base(api, incident)
    code = result["batch"]["code"]

    done = roll_back(api, incident, code)

    assert done.status_code == 200, done.text
    assert done.json()["rolled_back_by"] == "j.okafor"
    assert done.json()["rolled_back_at"] is not None
    assert listing(api, incident, "observations") == []
    assert listing(api, incident, "relationships") == []
    events = listing(api, incident, "timeline")["events"]
    assert [e["code"] for e in events] == ["EVT-001"]
    shown = listing(api, incident, f"imports/{code}/records")
    assert shown["total"] == 4
    assert all(r["tombstoned"] for r in shown["items"])
    assert listing(api, incident, "imports")[0]["rolled_back_at"] is not None


def test_rollback_needs_the_code_typed_and_cannot_repeat(api: Api, incident: str) -> None:
    code = base(api, incident)[0]["batch"]["code"]

    assert roll_back(api, incident, code, confirm="IM-9").status_code == 422
    assert len(listing(api, incident, "observations")) == 2
    assert roll_back(api, incident, code).status_code == 200
    assert roll_back(api, incident, code).status_code == 409


def test_only_a_lead_or_the_authors_may_roll_back(api: Api, incident: str) -> None:
    api.sign_in("s.patel")
    api.as_("j.okafor").post(
        f"/api/incidents/{incident}/members", json={"username": "s.patel", "role": "analyst"}
    )
    code = load(api, incident, bundle(host()), user="m.arden")["batch"]["code"]

    assert roll_back(api, incident, code, user="s.patel").status_code == 403
    assert roll_back(api, incident, code, user="r.lindqvist").status_code == 403
    assert roll_back(api, incident, code, user="m.arden").status_code == 200


def test_after_rollback_the_same_bundle_loads_again_as_a_new_import(
    api: Api, incident: str
) -> None:
    body = bundle(host(), ip(), comms())
    first = load(api, incident, body)
    roll_back(api, incident, first["batch"]["code"])

    again = load(api, incident, body)

    assert again["already_imported"] is False
    assert again["batch"]["code"] == "IM-002"
    assert again["batch"]["created"] == 3
    assert [o["code"] for o in listing(api, incident, "observations")] == ["HO-002", "IP-002"]


def test_preview_lists_claims_by_others_that_depend_on_the_import(api: Api, incident: str) -> None:
    result, _ = base(api, incident)
    code = result["batch"]["code"]
    obs = {o["name"]: o["code"] for o in listing(api, incident, "observations")}
    other = (
        api.as_("m.arden")
        .post(
            f"/api/incidents/{incident}/relationships",
            json={"type": "related-to", "source": obs["wks-fin-14"], "target": obs["10.20.4.11"]},
        )
        .json()
    )
    fd = finding(api, incident, "Uses the event")
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/findings/{fd['code']}/citations", json={"target": "EVT-002"}
    )

    preview = listing(api, incident, f"imports/{code}/rollback-preview")

    assert preview["total"] == 4
    assert preview["counts"] == {"observation": 2, "relationship": 1, "event": 1}
    found = {(d["claim"], d["cites"]) for d in preview["dependents"]}
    assert found == {(other["code"], "HO-001"), (fd["code"], "EVT-002")}
    assert {d["effect"] for d in preview["dependents"]} == {"cited record tombstoned"}
    assert {d["author"] for d in preview["dependents"]} == {"m.arden"}


def test_rollback_leaves_dependent_claims_in_place_but_unsupported(api: Api, incident: str) -> None:
    result, _ = base(api, incident)
    fd = finding(api, incident, "Uses the event")
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/findings/{fd['code']}/citations", json={"target": "EVT-002"}
    )
    assert listing(api, incident, f"findings/{fd['code']}")["support"]["supported"] is True

    roll_back(api, incident, result["batch"]["code"])

    shown = listing(api, incident, f"findings/{fd['code']}")
    assert shown["support"]["supported"] is False
    assert shown["citations"] == []


def test_matched_records_are_not_rolled_back(api: Api, incident: str) -> None:
    load(api, incident, bundle(host()))
    second = load(api, incident, bundle(host("x"), ip("y")))["batch"]["code"]

    roll_back(api, incident, second)

    assert [o["code"] for o in listing(api, incident, "observations")] == ["HO-001"]


def test_one_record_can_be_restored_with_its_citations(api: Api, incident: str) -> None:
    result, ev = base(api, incident)
    code = result["batch"]["code"]
    roll_back(api, incident, code)
    c = api.as_("m.arden")
    path = f"/api/incidents/{incident}/imports/{code}/records"

    needs_ends = c.post(f"{path}/RL-001/restore")
    for obs in ("HO-001", "IP-001"):
        assert c.post(f"{path}/{obs}/restore").status_code == 200
    restored = c.post(f"{path}/RL-001/restore")

    assert needs_ends.status_code == 409
    assert "Restore" in needs_ends.json()["detail"]
    assert restored.status_code == 200, restored.text
    assert restored.json()["tombstoned"] is False
    rel = listing(api, incident, "relationships")[0]
    assert [x["evidence"] for x in rel["citations"]] == [ev]
    shown = {
        r["code"]: r["tombstoned"]
        for r in listing(api, incident, f"imports/{code}/records")["items"]
    }
    assert shown == {"HO-001": False, "IP-001": False, "RL-001": False, "EVT-002": True}
    assert c.post(f"{path}/HO-001/restore").status_code == 409


def test_restore_refuses_a_key_taken_since_the_rollback(api: Api, incident: str) -> None:
    code = load(api, incident, bundle(host()))["batch"]["code"]
    roll_back(api, incident, code)
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations", json={"kind": "host", "name": "wks-fin-14"}
    )

    refused = api.as_("m.arden").post(
        f"/api/incidents/{incident}/imports/{code}/records/HO-001/restore"
    )

    assert refused.status_code == 409


def test_agent_import_lands_every_record_as_proposed(api: Api, incident: str) -> None:
    ev = str(upload(api, incident, content=b"a")["code"])
    client = importer(api, incident)
    body = bundle(host(), ip(), {**comms(), "citations": [{"evidence": ev}]}, event())

    response = send(client, incident, body)

    assert response.status_code == 201, response.text
    batch = response.json()["batch"]
    assert (batch["author"], batch["author_kind"]) == ("agent:edr-import", "agent")
    assert batch["author_issuer"] == "j.okafor"
    assert batch["review_state"] == "proposed"
    by_type = {c["type"]: c for c in batch["counts"]}
    assert by_type["observation"]["review"] == {"proposed": 2, "accepted": 0, "rejected": 0}
    assert by_type["relationship"]["review"] == {"proposed": 1, "accepted": 0, "rejected": 0}
    assert by_type["event"]["review"] == {"proposed": 1, "accepted": 0, "rejected": 0}
    rel = listing(api, incident, "relationships")[0]
    assert rel["review_state"] == "proposed"


def test_import_scope_is_enforced(api: Api, incident: str) -> None:
    from agents_support import as_agent, issue_token

    only_propose = as_agent(api, issue_token(api, incident, scopes=["read", "propose"])["token"])
    only_read = as_agent(
        api, issue_token(api, incident, agent="agent:ro", scopes=["read"])["token"]
    )

    denied = send(only_propose, incident, bundle(host()))
    read_only = send(only_read, incident, bundle(host()))

    assert denied.status_code == 403
    assert "import scope" in denied.json()["detail"]
    assert read_only.status_code == 403
    assert listing(api, incident, "imports") == []


def test_import_scope_alone_does_not_allow_other_writes(api: Api, incident: str) -> None:
    client = importer(api, incident)

    response = client.post(
        f"/api/incidents/{incident}/observations", json={"kind": "host", "name": "x"}
    )

    assert response.status_code == 403


def test_agent_cannot_roll_back_or_accept(api: Api, incident: str) -> None:
    client = importer(api, incident)
    code = send(client, incident, bundle(host())).json()["batch"]["code"]

    assert (
        client.post(
            f"/api/incidents/{incident}/imports/{code}/rollback", json={"confirm": code}
        ).status_code
        == 403
    )
    assert client.post(f"/api/incidents/{incident}/imports/{code}/accept").status_code == 403


def test_accept_all_valid_accepts_supported_claims_and_reports_the_rest(
    api: Api, incident: str
) -> None:
    ev = str(upload(api, incident, content=b"a")["code"])
    client = importer(api, incident)
    body = bundle(
        host(),
        ip(),
        {**comms(), "citations": [{"evidence": ev}]},
        event(citations=[{"evidence": ev}]),
        event("e2", description="No evidence behind this"),
        {
            "type": "finding",
            "id": "f1",
            "statement": "Via relationship",
            "citations": [{"target": "r1"}],
        },
    )
    code = send(client, incident, body).json()["batch"]["code"]

    result = api.as_("m.arden").post(f"/api/incidents/{incident}/imports/{code}/accept")

    assert result.status_code == 200, result.text
    out = result.json()
    assert sorted(out["accepted"]) == ["EVT-002", "FD-001", "HO-001", "IP-001", "RL-001"]
    assert [s["code"] for s in out["skipped"]] == ["EVT-003"]
    detail = listing(api, incident, f"imports/{code}")
    assert detail["review_state"] == "proposed"
    states = {
        r["code"]: r["review_state"]
        for r in listing(api, incident, f"imports/{code}/records")["items"]
    }
    assert states["RL-001"] == "accepted"
    assert states["EVT-003"] == "proposed"
    assert states["HO-001"] == "accepted"


def test_records_filter_by_type_and_review_state(api: Api, incident: str) -> None:
    client = importer(api, incident)
    code = send(client, incident, bundle(host(), ip(), comms(), event())).json()["batch"]["code"]

    events = listing(api, incident, f"imports/{code}/records?type=event")
    proposed = listing(api, incident, f"imports/{code}/records?review_state=proposed")
    page = listing(api, incident, f"imports/{code}/records?limit=2&offset=1")

    assert [r["code"] for r in events["items"]] == ["EVT-002"]
    assert events["items"][0]["record"] == "Scheduled task created"
    assert {r["code"] for r in proposed["items"]} == {"HO-001", "IP-001", "RL-001", "EVT-002"}
    assert (page["total"], len(page["items"])) == (4, 2)


def test_import_of_a_merged_away_key_matches_the_survivor_and_rollback_spares_it(
    api: Api, incident: str
) -> None:
    ev = str(upload(api, incident, content=b"a\nb\n")["code"])
    load(api, incident, bundle(host("a", "wks-a"), host("b", "wks-b"), host("c", "wks-c")))
    for absorbed, into in (("HO-003", "HO-002"), ("HO-002", "HO-001")):
        done = merge(
            api,
            incident,
            absorbed,
            into,
            resolutions={"name": "survivor"},
            citations=[{"evidence": ev}],
        )
        assert done.status_code in (200, 201), done.text

    result = load(api, incident, bundle(host("x", "wks-b"), host("y", "wks-c")))

    batch = result["batch"]
    assert (batch["created"], batch["matched"]) == (0, 2)
    shown = listing(api, incident, f"imports/{batch['code']}/records")
    assert {r["code"] for r in shown["items"]} == {"HO-001"}
    roll_back(api, incident, result["batch"]["code"])
    assert [o["code"] for o in listing(api, incident, "observations")] == ["HO-001"]
