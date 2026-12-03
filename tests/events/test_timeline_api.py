import csv
import hashlib
import io
import re
from typing import Any

import pytest
from agents_support import as_agent, issue_token
from events_support import event, evidence, host, skew
from observations_support import create
from pypdf import PdfReader
from reference_data_support import load_patterns
from support import Api


@pytest.fixture
def world(api: Api, incident: str) -> dict[str, str]:
    ho1 = host(api, incident, "fs-fin-01")
    ho2 = host(api, incident, "dc-01")
    create(api, incident, {"kind": "threat_actor", "name": "Unidentified Threat Actor"})
    load_patterns(api, "T1021.001")
    ev = evidence(api, incident)
    skew(api, incident, ho1, 192, ev)
    event(
        api,
        incident,
        description="Logon",
        time="2026-11-28T02:25:48Z",
        observations=[ho1],
        kind="authentication",
        attack_patterns=["T1021.001"],
        citations=[{"evidence": ev}],
    )
    event(
        api,
        incident,
        description="rclone created",
        time="2026-11-28T03:00:00Z",
        observations=[ho2],
        kind="execution",
        threat_actors=["TA-001"],
        user="j.okafor",
    )
    event(
        api,
        incident,
        description="Earlier, skewed",
        time="2026-11-28T02:27:00Z",
        observations=[ho1],
        end_time="2026-11-28T02:40:00Z",
    )
    return {"ho1": ho1, "ho2": ho2, "ev": ev}


def timeline(api: Api, incident: str, **params: Any) -> dict[str, Any]:
    response = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/timeline", params=params)
    assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out


def codes(tl: dict[str, Any]) -> list[str]:
    """Event codes, without EVT-001, the Event written when the Incident opened."""
    return [e["code"] for e in tl["events"] if e["code"] != "EVT-001"]


def test_ordered_by_skew_applied_time_with_counts(api: Api, incident: str, world: object) -> None:
    tl = timeline(api, incident)
    # 02:25:48 + 3m12s = 02:29:00 and 02:27:00 + 3m12s = 02:30:12
    assert codes(tl) == ["EVT-002", "EVT-004", "EVT-003"]
    assert (tl["total"], tl["matched"], tl["uncited"]) == (4, 4, 2)
    assert tl["columns"][0]["key"] == "time"


def test_filters(api: Api, incident: str, world: dict[str, str]) -> None:
    assert codes(timeline(api, incident, host=world["ho2"])) == ["EVT-003"]
    assert codes(timeline(api, incident, kind="execution")) == ["EVT-003"]
    assert codes(timeline(api, incident, text="rclone")) == ["EVT-003"]
    assert codes(timeline(api, incident, author="j.okafor")) == ["EVT-003"]
    assert codes(timeline(api, incident, threat_actor="ta-001")) == ["EVT-003"]
    assert codes(timeline(api, incident, attack_pattern="T1021")) == ["EVT-002"]
    assert codes(timeline(api, incident, citations="cites")) == ["EVT-002"]
    assert codes(timeline(api, incident, citations="without")) == ["EVT-004", "EVT-003"]
    assert timeline(api, incident, review_state="proposed")["matched"] == 0
    both = timeline(api, incident, review_state=["accepted", "proposed"])
    assert both["matched"] == 4
    assert timeline(api, incident, host=world["ho1"])["total"] == 4


def test_time_range_uses_skew_applied_time(api: Api, incident: str, world: object) -> None:
    assert codes(
        timeline(api, incident, **{"from": "2026-11-28T02:28:00Z", "to": "2026-11-28T02:29:30Z"})
    ) == ["EVT-002"]
    assert (
        codes(
            timeline(
                api, incident, **{"from": "2026-11-28T02:00:00Z", "to": "2026-11-28T02:26:00Z"}
            )
        )
        == []
    )
    assert "EVT-004" in codes(timeline(api, incident, **{"from": "2026-11-28T02:35:00Z"}))


def test_columns_time_always_first_and_validated(api: Api, incident: str, world: object) -> None:
    tl = timeline(api, incident, columns=["description", "time", "author"])
    assert [c["key"] for c in tl["columns"]] == ["time", "description", "author"]
    assert len(tl["available_columns"]) == 13
    bad = api.as_("m.arden").get(f"/api/incidents/{incident}/timeline", params={"columns": "nope"})
    assert bad.status_code == 422


def test_timeline_has_no_write_routes(api: Api, incident: str) -> None:
    url = f"/api/incidents/{incident}/timeline"
    for method in ("post", "put", "patch", "delete"):
        assert getattr(api.as_("j.okafor"), method)(url).status_code == 405


def test_non_members_get_404(api: Api, incident: str) -> None:
    api.sign_in("k.mensah")
    assert api.as_("k.mensah").get(f"/api/incidents/{incident}/timeline").status_code == 404


def test_saved_filters_store_columns_and_validate(api: Api, incident: str) -> None:
    base = f"/api/incidents/{incident}/timeline/filters"
    body = {
        "name": "Accepted, fs-fin-01 only",
        "filters": {"review_state": ["accepted"], "host": ["HO-001"]},
        "columns": ["author", "description"],
    }
    made = api.as_("m.arden").post(base, json=body)
    assert made.status_code == 201, made.text
    assert made.json()["columns"] == ["time", "author", "description"]
    assert made.json()["filters"]["host"] == ["HO-001"]
    assert (
        api.as_("m.arden").post(base, json={**body, "name": "ACCEPTED, FS-FIN-01 ONLY"}).status_code
        == 409
    )
    assert (
        api.as_("m.arden").post(base, json={**body, "name": "x", "columns": ["zz"]}).status_code
        == 422
    )
    assert (
        api.as_("m.arden")
        .post(base, json={**body, "name": "y", "columns": ["time", "time"]})
        .status_code
        == 422
    )
    assert api.as_("r.lindqvist").post(base, json=body).status_code == 403
    fid = made.json()["id"]
    renamed = api.as_("m.arden").put(f"{base}/{fid}", json={**body, "name": "Renamed"})
    assert renamed.json()["name"] == "Renamed"
    assert [f["name"] for f in api.as_("r.lindqvist").get(base).json()] == ["Renamed"]
    assert api.as_("m.arden").delete(f"{base}/{fid}").status_code == 204
    assert api.as_("m.arden").get(base).json() == []


def export(api: Api, incident: str, fmt: str, user: str = "j.okafor", **body: Any) -> Any:
    return api.as_(user).post(
        f"/api/incidents/{incident}/timeline/export", json={"format": fmt, **body}
    )


def test_csv_export_uses_filter_and_columns_and_records_the_hash(
    api: Api, incident: str, world: dict[str, str]
) -> None:
    response = export(
        api, incident, "csv", filters={"host": [world["ho1"]]}, columns=["description", "citations"]
    )
    assert response.status_code == 200
    rows = list(csv.reader(io.StringIO(response.text)))
    assert rows[0] == ["Time", "Description", "Citations"]
    assert [r[1] for r in rows[1:]] == ["Logon", "Earlier, skewed"]
    assert rows[1][0] == "2026-11-28T02:29:00Z"
    assert rows[1][2].startswith(f"{world['ev']} sha256:")
    digest = hashlib.sha256(response.content).hexdigest()
    assert response.headers["x-export-sha256"] == digest
    audit = api.as_("j.okafor").get(f"/api/incidents/{incident}/audit").json()
    export_entries = [a for a in audit if a["entity_type"] == "timeline_export"]
    assert export_entries[0]["after"]["sha256"] == digest
    assert export_entries[0]["author"] == "j.okafor"
    [last] = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/timeline/exports").json()
    assert (last["sha256"], last["format"], last["event_count"]) == (digest, "csv", 2)


def test_csv_neutralises_formulas_and_adds_original_times(api: Api, incident: str) -> None:
    event(api, incident, description='=HYPERLINK("x")', original_timestamp="02:25:48 local")
    text = export(api, incident, "csv", columns=["description"], include_original=True).text
    rows = list(csv.reader(io.StringIO(text)))
    assert rows[1][1] == '\'=HYPERLINK("x")'
    assert rows[0][2:] == [
        "Recorded time (UTC, no skew)",
        "Skew (seconds)",
        "Original timestamp",
        "Source zone",
    ]
    assert rows[1][4] == "02:25:48 local"


def test_json_export_has_full_records(api: Api, incident: str, world: dict[str, str]) -> None:
    doc = export(api, incident, "json", columns=["description"]).json()
    assert doc["incident"]["code"] == incident
    assert doc["matched"] == 4
    first = doc["events"][0]
    assert first["code"] == "EVT-002"
    assert first["recorded_time"] == "2026-11-28T02:25:48Z"
    assert first["clock_skew"]["offset_seconds"] == 192
    assert first["citations"][0]["evidence"] == world["ev"]
    assert first["attack_patterns"] == ["T1021.001"]


def test_proposed_events_can_be_left_out(api: Api, incident: str, world: object) -> None:
    agent = as_agent(api, issue_token(api, incident)["token"])
    made = agent.post(
        f"/api/incidents/{incident}/events",
        json={"description": "Agent guess", "time": "2026-11-28T02:40:00Z"},
    )
    assert made.status_code == 201
    all_rows = export(api, incident, "csv").text.count("EVT-")
    some = export(api, incident, "csv", include_proposed=False).text.count("EVT-")
    assert (all_rows, some) == (5, 4)


def test_stix_bundle(api: Api, incident: str, world: dict[str, str]) -> None:
    response = export(api, incident, "stix")
    assert response.headers["content-type"].startswith("application/stix+json")
    bundle = response.json()
    assert bundle["type"] == "bundle"
    assert bundle["id"].startswith("bundle--")
    kinds = [o["type"] for o in bundle["objects"]]
    assert kinds.count("x-imladris-event") == 4
    assert {"incident", "identity", "threat-actor", "attack-pattern", "relationship"} <= set(kinds)
    ids = [o["id"] for o in bundle["objects"]]
    assert len(ids) == len(set(ids))
    refs = {
        o[k]
        for o in bundle["objects"]
        for k in ("source_ref", "target_ref", "created_by_ref")
        if k in o
    }
    assert refs <= set(ids)
    ev = next(o for o in bundle["objects"] if o.get("name") == "EVT-002")
    assert ev["first_observed"] == "2026-11-28T02:29:00Z"
    assert ev["x_imladris_clock_skew_seconds"] == 192


def test_stix_events_are_an_extension_and_carry_review_state_not_confidence(
    api: Api, incident: str, world: object
) -> None:
    objects = export(api, incident, "stix").json()["objects"]
    definitions = [o for o in objects if o["type"] == "extension-definition"]
    assert len(definitions) == 1
    definition = definitions[0]
    assert definition["extension_types"] == ["new-sdo"]
    assert definition["created_by_ref"] in {o["id"] for o in objects}
    events = [o for o in objects if o["type"] == "x-imladris-event"]
    assert len(events) == 4
    for e in events:
        assert e["extensions"] == {definition["id"]: {"extension_type": "new-sdo"}}
        assert "confidence" not in e
        assert e["x_imladris_review_state"] in {"accepted", "proposed", "rejected"}


def pdf_text(pdf: bytes) -> str:
    return "".join(p.extract_text() for p in PdfReader(io.BytesIO(pdf)).pages)


def test_pdf_export(api: Api, incident: str, world: object) -> None:
    response = export(api, incident, "pdf", columns=["description", "host", "citations"])
    assert response.content.startswith(b"%PDF")
    assert response.headers["content-disposition"].endswith('-timeline.pdf"')


def test_pdf_footer_names_the_incident_and_counts_pages(
    api: Api, incident: str, world: object
) -> None:
    text = pdf_text(export(api, incident, "pdf").content)
    assert "INC-0001 Timeline" in text
    assert re.search(r"Page 1 of \d+", text)


def test_restricted_excerpts_are_never_exported(api: Api, incident: str) -> None:
    api.sign_in("k.mensah")
    open_ev = evidence(api, incident)
    secret = evidence(
        api, incident, restricted_to="m.arden", content=b"secret bytes\n", filename="s.log"
    )
    event(
        api,
        incident,
        citations=[
            {"evidence": secret, "excerpt": "TOP-SECRET-EXCERPT", "locator": "SECRET-LOC"},
            {"evidence": open_ev, "excerpt": "open excerpt"},
        ],
    )
    for fmt in ("csv", "json", "stix", "pdf"):
        for user in ("m.arden", "j.okafor"):
            out = export(api, incident, fmt, user=user)
            assert out.status_code == 200
            assert b"TOP-SECRET-EXCERPT" not in out.content, fmt
            assert b"SECRET-LOC" not in out.content, fmt
    doc = export(api, incident, "json").json()
    cites = {c["evidence"]: c for c in doc["events"][0]["citations"]}
    assert len(cites[secret]["sha256"]) == 64
    assert cites[open_ev]["excerpt"] == "open excerpt"
    assert b"open excerpt" in export(api, incident, "stix").content
    assert "open excerpt" in pdf_text(export(api, incident, "pdf").content)


def test_pdf_renders_non_latin1_text(api: Api, incident: str) -> None:
    text = "Вход svc_backup → Έλεγχος żółć ≥ 3 “quoted” €"
    event(api, incident, description=text)
    pdf = export(api, incident, "pdf", columns=["description"]).content
    got = pdf_text(pdf)
    assert text in got.replace("\n", " ")
    assert "?" not in got.replace(" ", "")


def test_an_event_on_two_skewed_hosts_applies_the_first_and_names_the_other(
    api: Api, incident: str, world: dict[str, str]
) -> None:
    skew(api, incident, world["ho2"], 60, world["ev"])
    event(api, incident, description="Lateral", observations=[world["ho1"], world["ho2"]])

    lateral = next(e for e in timeline(api, incident)["events"] if e["description"] == "Lateral")

    assert lateral["skew"]["host"]["code"] == world["ho1"]
    assert lateral["other_skew_hosts"] == [world["ho2"]]


def test_an_event_with_one_skewed_host_names_no_other(
    api: Api, incident: str, world: dict[str, str]
) -> None:
    assert all(e["other_skew_hosts"] == [] for e in timeline(api, incident)["events"])
