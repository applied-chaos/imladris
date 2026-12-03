from typing import Any

from evidence_support import upload
from imports_support import NDJSON, bundle, comms, event, host, importer, ip, listing, load, send
from observations_support import create
from support import Api


def codes(api: Api, incident: str, path: str) -> list[str]:
    return [i["code"] for i in listing(api, incident, path)]


def test_import_creates_records_with_bundle_local_ids_and_records_the_batch(
    api: Api, incident: str
) -> None:
    ev = str(upload(api, incident, content=b"a\nb\n")["code"])
    body = bundle(
        host(),
        ip(),
        {**comms(), "citations": [{"evidence": ev}]},
        event(citations=[{"evidence": ev}]),
        {
            "type": "verdict",
            "id": "v1",
            "observation": "h1",
            "verdict": "suspicious",
            "citations": [{"evidence": ev}],
        },
        {
            "type": "finding",
            "id": "f1",
            "statement": "Host talks to the address",
            "citations": [{"target": "r1"}, {"target": "e1"}, {"target": ev}],
        },
    )

    result = load(api, incident, body)

    batch = result["batch"]
    assert result["already_imported"] is False
    assert (batch["code"], batch["source"], batch["author"]) == ("IM-001", "EDR export", "m.arden")
    assert (batch["bundle_version"], batch["records"], batch["created"]) == ("1.0", 6, 6)
    assert len(batch["sha256"]) == 64
    assert {c["type"]: c["created"] for c in batch["counts"]} == {
        "observation": 2,
        "relationship": 1,
        "event": 1,
        "finding": 1,
        "verdict": 1,
    }
    assert codes(api, incident, "observations") == ["HO-001", "IP-001"]
    rel = listing(api, incident, "relationships")[0]
    assert (rel["source"]["code"], rel["target"]["code"]) == ("HO-001", "IP-001")
    found = listing(api, incident, "findings/FD-001")
    assert {c["target"] for c in found["citations"]} == {"RL-001", "EVT-002", ev}
    assert found["support"]["supported"] is True
    timeline = listing(api, incident, "timeline")
    assert any(e["import_code"] == "IM-001" for e in timeline["events"])


def test_reimporting_the_same_bundle_changes_nothing(api: Api, incident: str) -> None:
    body = bundle(host(), ip(), comms(), event())
    first = load(api, incident, body)
    before = listing(api, incident, "audit")

    again = load(api, incident, body)

    assert again["already_imported"] is True
    assert again["batch"]["code"] == first["batch"]["code"]
    assert listing(api, incident, "audit") == before
    assert len(listing(api, incident, "imports")) == 1


def test_a_changed_bundle_matches_existing_records_by_natural_key(api: Api, incident: str) -> None:
    load(api, incident, bundle(host(), ip(), comms()))

    second = load(
        api, incident, bundle(host("x"), ip("y"), comms("z", "x", "y"), ip("w", "10.0.0.9"))
    )

    batch = second["batch"]
    assert (batch["code"], batch["records"], batch["created"], batch["matched"]) == (
        "IM-002",
        4,
        1,
        3,
    )
    assert codes(api, incident, "observations") == ["HO-001", "IP-001", "IP-002"]
    assert len(listing(api, incident, "relationships")) == 1


def test_matching_follows_a_merge_to_the_surviving_observation(api: Api, incident: str) -> None:
    load(api, incident, bundle(ip("a", "10.0.0.1"), ip("b", "10.0.0.2")))
    ev = str(upload(api, incident, content=b"x")["code"])
    merged = api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations/IP-002/merge",
        json={
            "into": "IP-001",
            "resolutions": {"address": "survivor"},
            "citations": [{"evidence": ev}],
        },
    )
    assert merged.status_code == 201, merged.text

    again = load(api, incident, bundle(ip("b", "10.0.0.2"), host()))

    assert [(c["created"], c["matched"]) for c in again["batch"]["counts"]] == [(1, 1)]
    assert sorted(codes(api, incident, "observations")) == ["HO-001", "IP-001"]


def test_a_malformed_record_refuses_the_whole_bundle_and_names_it(api: Api, incident: str) -> None:
    response = send(api.as_("m.arden"), incident, bundle(host(), event(precision="fortnight")))

    assert response.status_code == 422
    assert response.json()["detail"][0].startswith("record e1: precision:")
    assert listing(api, incident, "observations") == []
    assert listing(api, incident, "imports") == []


def test_semantic_errors_are_reported_per_record(api: Api, incident: str) -> None:
    body = bundle(
        host(),
        {"type": "observation", "id": "ip1", "data": {"kind": "ip_address", "address": "nope"}},
        comms(),
        {**comms("r2", "h1", "h1")},
    )

    response = send(api.as_("m.arden"), incident, body)

    assert response.status_code == 422
    problems = response.json()["detail"]
    assert any(p.startswith("record ip1:") for p in problems)
    assert any(p.startswith("record r1:") and "ip1" in p for p in problems)
    assert any(p.startswith("record r2:") for p in problems)
    assert listing(api, incident, "imports") == []


def test_duplicate_ids_and_unknown_version_are_refused(api: Api, incident: str) -> None:
    client = api.as_("m.arden")

    dup = send(client, incident, bundle(host(), host()))
    old = send(client, incident, {**bundle(host()), "bundle_version": "0.9"})

    assert dup.status_code == 422
    assert "used more than once" in dup.text
    assert old.status_code == 422
    assert "not supported" in old.text


def test_bundle_ids_may_not_look_like_record_codes(api: Api, incident: str) -> None:
    response = send(api.as_("m.arden"), incident, bundle(host("HO-001")))

    assert response.status_code == 422


def test_references_to_existing_records_use_their_codes(api: Api, incident: str) -> None:
    existing = create(api, incident, {"kind": "host", "name": "fs-fin-01"})

    result = load(
        api,
        incident,
        bundle(
            {
                "type": "observation",
                "id": "s1",
                "data": {
                    "kind": "service",
                    "protocol": "tcp",
                    "port": 445,
                    "host": existing["code"],
                },
            }
        ),
    )

    assert result["batch"]["created"] == 1
    svc = listing(api, incident, "observations/SV-001")
    assert svc["attributes"]["host"] == "HO-001"


def test_observation_references_resolve_in_any_order(api: Api, incident: str) -> None:
    service = {
        "type": "observation",
        "id": "s1",
        "data": {"kind": "service", "protocol": "tcp", "port": 22, "host": "h1"},
    }

    load(api, incident, bundle(service, host()))

    assert listing(api, incident, "observations/SV-001")["attributes"]["host"] == "HO-001"


def test_coarse_event_precision_is_a_warning_not_an_error(api: Api, incident: str) -> None:
    result = load(
        api,
        incident,
        bundle(host(), event(precision="minute"), event("e2", description="Other")),
    )

    batch = result["batch"]
    assert batch["warnings"] == 1
    assert batch["validation_warnings"] == [
        {"message": "minute precision", "count": 1, "type": "event"}
    ]
    shown = listing(api, incident, f"imports/{batch['code']}/records?warnings_only=true")
    assert [r["code"] for r in shown["items"]] == ["EVT-002"]


def test_ndjson_bundle_has_its_header_on_the_first_line(api: Api, incident: str) -> None:
    import json

    lines = [{"bundle_version": "1.0", "source": "nmap scan"}, host(), ip(), comms()]
    raw = "\n".join(json.dumps(x) for x in lines).encode()

    response = send(api.as_("m.arden"), incident, raw, NDJSON)

    assert response.status_code == 201, response.text
    assert response.json()["batch"]["source"] == "nmap scan"
    assert len(listing(api, incident, "relationships")) == 1


def test_ndjson_errors_name_the_line(api: Api, incident: str) -> None:
    import json

    lines = [{"bundle_version": "1.0", "source": "x"}, host(), {"type": "event", "id": "e1"}]
    raw = "\n".join(json.dumps(x) for x in lines).encode()

    response = send(api.as_("m.arden"), incident, raw, NDJSON)

    assert response.status_code == 422
    assert "line 3" in " ".join(response.json()["detail"])


def test_bundle_schema_is_published_and_versioned(api: Api, incident: str) -> None:
    schema = api.as_("m.arden").get("/api/import-bundle/schema").json()

    assert schema["title"] == "BundleIn"
    assert set(schema["properties"]) == {"bundle_version", "source", "records"}
    kinds = {
        d["properties"]["type"]["const"]
        for d in schema["$defs"].values()
        if "type" in d.get("properties", {}) and "const" in d["properties"]["type"]
    }
    assert kinds == {
        "observation",
        "relationship",
        "event",
        "finding",
        "verdict",
        "clock_skew",
        "reference_link",
    }


def test_viewers_cannot_import_and_a_closed_incident_refuses(api: Api, incident: str) -> None:
    assert send(api.as_("r.lindqvist"), incident, bundle(host())).status_code == 403
    assert send(api.as_("k.mensah"), incident, bundle(host())).status_code == 404


def _skew(host_ref: str = "h1", offset: int = 192, evidence: str = "EV-001") -> dict[str, Any]:
    return {
        "type": "clock_skew",
        "id": "s1",
        "host": host_ref,
        "offset_seconds": offset,
        "citations": [{"evidence": evidence}],
    }


def test_clock_skew_records_apply_match_and_refuse_a_conflicting_skew(
    api: Api, incident: str
) -> None:
    upload(api, incident)
    first = load(api, incident, bundle(host(), _skew()))
    assert {c["type"]: c["created"] for c in first["batch"]["counts"]} == {
        "observation": 1,
        "clock_skew": 1,
    }
    again = load(api, incident, bundle(host(), _skew(), source="again"))
    assert {c["type"]: c["matched"] for c in again["batch"]["counts"]}["clock_skew"] == 1

    response = send(api.as_("m.arden"), incident, bundle(host(), _skew(offset=60), source="third"))

    assert response.status_code == 422
    assert "already has a Clock Skew of 192 s" in response.text


def test_an_agent_import_keeps_claims_proposed_whatever_the_bundle_says(
    api: Api, incident: str
) -> None:
    claim = {"type": "finding", "id": "f1", "statement": "Claimed", "review_state": "accepted"}

    load_as_agent = send(importer(api, incident), incident, bundle(claim))

    assert load_as_agent.status_code == 201, load_as_agent.text
    findings = api.as_("m.arden").get(f"/api/incidents/{incident}/findings").json()["items"]
    assert [f["review_state"] for f in findings] == ["proposed"]


def test_a_human_import_carries_a_rejected_review_state(api: Api, incident: str) -> None:
    claim = {"type": "finding", "id": "f1", "statement": "Claimed", "review_state": "rejected"}

    load(api, incident, bundle(claim))

    findings = api.as_("m.arden").get(f"/api/incidents/{incident}/findings").json()["items"]
    assert [f["review_state"] for f in findings] == ["rejected"]


def test_a_matched_finding_gains_the_new_citations_and_rollback_takes_them_back(
    api: Api, incident: str
) -> None:
    upload(api, incident)
    upload(api, incident, content=b"second\n", filename="b.log", title="Second")
    finding = {"type": "finding", "id": "f1", "statement": "Claimed", "citations": []}
    load(api, incident, bundle(finding))
    cited = {**finding, "citations": [{"target": "EV-001"}, {"target": "EV-002"}]}

    second = load(api, incident, bundle(cited, source="more"))

    code = second["batch"]["code"]
    assert second["batch"]["matched"] == 1
    base = f"/api/incidents/{incident}/findings/FD-001"
    assert len(api.as_("m.arden").get(base).json()["citations"]) == 2
    rolled = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/imports/{code}/rollback", json={"confirm": code}
    )
    assert rolled.status_code == 200, rolled.text
    assert api.as_("m.arden").get(base).json()["citations"] == []
