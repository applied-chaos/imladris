from events_support import event
from imports_support import bundle, host, load
from imports_support import event as bundled_event
from report_support import preview, scenario
from review_support import agent_client
from support import Api


def test_preview_includes_accepted_supported_findings_with_footnotes(
    api: Api, incident: str
) -> None:
    scenario(api, incident)

    report = preview(api, incident)

    assert [f["code"] for f in report["findings"]] == ["FD-001"]
    included = report["findings"][0]
    assert included["statement"] == "Initial access was via the VPN account svc_backup"
    notes = {n["number"]: n for n in report["footnotes"]}
    supporting = [notes[i] for i in included["footnotes"]]
    refuting = [notes[i] for i in included["refuting"]]
    assert [(n["evidence"], n["locator"]) for n in supporting] == [
        ("EV-001", "line 2"),
        ("EV-001", ""),
    ]
    assert len(supporting[0]["sha256"]) == 64
    assert [(n["evidence"], n["excerpt"]) for n in refuting] == [("EV-002", "password rotated")]
    assert refuting[0]["refutes"] == ["FD-001"]


def test_preview_lists_what_it_left_out_and_why(api: Api, incident: str) -> None:
    scenario(api, incident)

    report = preview(api, incident)

    assert {c["code"]: c["reason"] for c in report["excluded"]} == {
        "FD-002": "unsupported",
        "FD-003": "proposed",
    }
    assert [c["code"] for c in report["refuting"]] == ["FD-001"]
    assert report["uncited_events"] == ["EVT-003"]


def test_timeline_excerpt_has_accepted_events_and_flags_missing_evidence(
    api: Api, incident: str
) -> None:
    scenario(api, incident)

    events = {e["code"]: e for e in preview(api, incident)["events"]}

    assert events["EVT-002"]["footnotes"]
    assert not events["EVT-002"]["uncited"]
    assert events["EVT-003"]["uncited"]
    assert events["EVT-003"]["footnotes"] == []
    assert "EVT-001" not in events


def test_a_range_event_shows_its_duration(api: Api, incident: str) -> None:
    event(
        api,
        incident,
        description="4.2 GB outbound",
        time="2026-11-28T03:05:00Z",
        end_time="2026-11-28T03:52:00Z",
    )

    events = {e["code"]: e for e in preview(api, incident)["events"]}

    assert events["EVT-002"]["duration_minutes"] == 47


def test_excluded_count_is_findings_only(api: Api, incident: str) -> None:
    scenario(api, incident)
    agent_client(api, incident).post(
        f"/api/incidents/{incident}/events",
        json={"description": "Agent guess", "time": "2026-11-28T04:00:00Z"},
    )

    report = preview(api, incident)

    assert len(report["excluded"]) == 3
    assert report["counts"]["excluded"] == 2


def test_a_rolled_back_import_stays_out_of_the_report(api: Api, incident: str) -> None:
    scenario(api, incident)
    loaded = load(
        api,
        incident,
        bundle(
            host("h9", "wks-fin-99"),
            bundled_event("e9", description="Imported event", observations=["h9"]),
            {
                "type": "finding",
                "id": "f9",
                "statement": "Imported finding",
                "citations": [{"target": "EV-001"}],
            },
        ),
    )
    assert "Imported finding" in [f["statement"] for f in preview(api, incident)["findings"]]

    code = loaded["batch"]["code"]
    response = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/imports/{code}/rollback", json={"confirm": code}
    )
    assert response.status_code == 200, response.text

    report = preview(api, incident)
    assert "Imported finding" not in [f["statement"] for f in report["findings"]]
    assert "Imported event" not in [e["description"] for e in report["events"]]
    assert "Imported finding" not in [x["code"] for x in report["excluded"]]
