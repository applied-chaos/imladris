from events_support import event
from report_support import preview, scenario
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
