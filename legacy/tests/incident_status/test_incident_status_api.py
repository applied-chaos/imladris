from typing import Any

from events_support import event
from support import Api

PHASES = ["open", "contained", "eradicated", "recovered", "closed"]


def status_path(incident: str) -> str:
    return f"/api/incidents/{incident}/status"


def move(
    api: Api,
    incident: str,
    to: str,
    note: str = "Containment confirmed by EDR",
    *,
    user: str = "j.okafor",
    expect: int = 200,
) -> dict[str, Any]:
    response = api.as_(user).post(status_path(incident), json={"to": to, "note": note})
    assert response.status_code == expect, response.text
    out: dict[str, Any] = response.json()
    return out


def reopen(
    api: Api,
    incident: str,
    note: str = "Beaconing resumed",
    *,
    user: str = "j.okafor",
    expect: int = 200,
) -> dict[str, Any]:
    response = api.as_(user).post(f"{status_path(incident)}/reopen", json={"note": note})
    assert response.status_code == expect, response.text
    out: dict[str, Any] = response.json()
    return out


def close(api: Api, incident: str) -> None:
    for phase in PHASES[1:]:
        move(api, incident, phase)


def test_new_incident_is_open_with_the_phases_laid_out(api: Api, incident: str) -> None:
    out = api.as_("r.lindqvist").get(status_path(incident)).json()
    assert out["status"] == "open"
    assert out["next"] == "contained"
    assert [(p["status"], p["state"]) for p in out["phases"]] == [
        ("open", "current"),
        ("contained", "next"),
        ("eradicated", "next"),
        ("recovered", "next"),
        ("closed", "next"),
    ]
    assert out["phases"][0]["reached_at"] is not None
    assert out["phases"][1]["reached_at"] is None
    [opened] = out["changes"]
    assert (opened["event"], opened["from_status"], opened["to_status"]) == (
        "EVT-001",
        None,
        "open",
    )
    assert (opened["note"], opened["by"]) == ("Incident opened", "j.okafor")
    assert out["read_only"] is False
    assert out["close_blocked"] == "An Incident must pass through recovered before it can close."


def test_lead_moves_the_incident_forward_and_each_change_is_an_event(
    api: Api, incident: str
) -> None:
    out = move(api, incident, "contained", "VPN account disabled")
    assert out["status"] == "contained"
    assert out["next"] == "eradicated"
    assert [p["state"] for p in out["phases"]] == ["done", "current", "next", "next", "next"]
    change = out["changes"][0]
    assert (change["from_status"], change["to_status"]) == ("open", "contained")
    assert change["note"] == "VPN account disabled"
    assert change["by"] == "j.okafor"
    assert change["event"] == "EVT-002"

    assert api.as_("m.arden").get(f"/api/incidents/{incident}").json()["status"] == "contained"
    timeline = api.as_("m.arden").get(f"/api/incidents/{incident}/timeline").json()
    row = next(e for e in timeline["events"] if e["code"] == "EVT-002")
    assert "open → contained" in row["description"]
    assert "VPN account disabled" in row["description"]
    assert row["author"] == "j.okafor"
    assert row["review_state"] == "accepted"


def test_status_changes_are_audited(api: Api, incident: str) -> None:
    move(api, incident, "contained", "Isolated fs-fin-01")
    audit = api.as_("j.okafor").get(f"/api/incidents/{incident}/audit").json()
    changes = [e for e in audit if e["entity_type"] == "incident_status_change"]
    assert len(changes) == 2
    assert changes[0]["after"]["note"] == "Isolated fs-fin-01"
    assert changes[0]["after"]["to_status"] == "contained"
    assert changes[1]["after"]["to_status"] == "open"


def test_only_the_next_phase_is_allowed_and_a_note_is_required(api: Api, incident: str) -> None:
    move(api, incident, "eradicated", expect=422)
    move(api, incident, "open", expect=422)
    move(api, incident, "closed", expect=422)
    move(api, incident, "contained", "", expect=422)
    move(api, incident, "contained", "   ", expect=422)
    move(api, incident, "sideways", expect=422)
    assert api.as_("j.okafor").get(status_path(incident)).json()["status"] == "open"
    move(api, incident, "contained")
    move(api, incident, "contained", expect=422)


def test_only_a_lead_changes_status(api: Api, incident: str) -> None:
    move(api, incident, "contained", user="m.arden", expect=403)
    move(api, incident, "contained", user="r.lindqvist", expect=403)
    move(api, incident, "contained", user="k.mensah", expect=404)
    assert api.as_("k.mensah").get(status_path(incident)).status_code == 404


def test_closing_needs_recovered_then_makes_the_incident_read_only(api: Api, incident: str) -> None:
    for phase in PHASES[1:4]:
        move(api, incident, phase)
    out = move(api, incident, "closed", "Handed back to Finance")
    assert out["status"] == "closed"
    assert out["read_only"] is True
    assert out["next"] is None
    assert [p["state"] for p in out["phases"]] == ["done", "done", "done", "done", "current"]
    assert [c["event"] for c in out["changes"]] == [
        "EVT-005",
        "EVT-004",
        "EVT-003",
        "EVT-002",
        "EVT-001",
    ]

    base = f"/api/incidents/{incident}"
    event(api, incident, expect=409)
    event(api, incident, user="j.okafor", expect=409)
    members = api.as_("j.okafor").post(
        f"{base}/members", json={"username": "k.mensah", "role": "viewer"}
    )
    assert members.status_code == 409
    assert "read-only" in members.json()["detail"]
    assert api.as_("m.arden").post(f"{base}/findings", json={"statement": "x"}).status_code == 409
    move(api, incident, "closed", expect=409)

    assert api.as_("m.arden").get(f"{base}/timeline").status_code == 200
    assert api.as_("r.lindqvist").get(f"{base}/findings").status_code == 200
    export = api.as_("r.lindqvist").post(f"{base}/timeline/export", json={"format": "csv"})
    assert export.status_code == 200, export.text


def test_lead_reopens_a_closed_incident_and_it_is_audited(api: Api, incident: str) -> None:
    close(api, incident)
    out = reopen(api, incident, "Beaconing resumed on wks-fin-14")
    assert out["status"] == "open"
    assert out["read_only"] is False
    assert [p["state"] for p in out["phases"]] == ["current", "next", "next", "next", "next"]
    assert out["phases"][1]["reached_at"] is None
    latest = out["changes"][0]
    assert (latest["from_status"], latest["to_status"]) == ("closed", "open")
    assert latest["kind"] == "reopen"
    assert latest["note"] == "Beaconing resumed on wks-fin-14"
    assert latest["event"] == "EVT-006"

    event(api, incident)
    audit = api.as_("j.okafor").get(f"/api/incidents/{incident}/audit").json()
    reopened = [
        e
        for e in audit
        if e["entity_type"] == "incident"
        and e["action"] == "update"
        and e["after"].get("status") == "open"
    ]
    assert len(reopened) == 1
    assert reopened[0]["author"] == "j.okafor"
    assert any(
        e["entity_type"] == "incident_status_change" and e["after"]["to_status"] == "open"
        for e in audit
    )


def test_reopening_keeps_the_original_open_time_and_dates_the_status_from_the_reopen(
    api: Api, incident: str
) -> None:
    opened = api.as_("j.okafor").get(status_path(incident)).json()["phases"][0]["reached_at"]
    close(api, incident)
    out = reopen(api, incident)
    assert out["phases"][0]["reached_at"] == opened
    assert out["since"] == out["changes"][0]["at"]


def test_reopen_rules(api: Api, incident: str) -> None:
    reopen(api, incident, expect=409)
    close(api, incident)
    reopen(api, incident, "", expect=422)
    reopen(api, incident, user="m.arden", expect=403)
    reopen(api, incident, user="k.mensah", expect=404)
    reopen(api, incident)
    reopen(api, incident, expect=409)


def test_reopened_incident_can_run_the_phases_again(api: Api, incident: str) -> None:
    close(api, incident)
    reopen(api, incident)
    out = move(api, incident, "contained", "Second containment")
    assert out["phases"][1]["state"] == "current"
    assert len(out["changes"]) == 7


def test_status_events_are_not_editable_or_deletable(api: Api, incident: str) -> None:
    move(api, incident, "contained")
    path = f"/api/incidents/{incident}/events/EVT-002"
    assert api.as_("m.arden").patch(path, json={"description": "edited"}).status_code == 409
    assert api.as_("m.arden").delete(path).status_code == 409
    own = event(api, incident)
    assert (
        api.as_("m.arden").delete(f"/api/incidents/{incident}/events/{own['code']}").status_code
        == 204
    )


def test_status_event_sits_among_other_events_by_time(api: Api, incident: str) -> None:
    event(api, incident, time="2026-11-28T02:25:48Z")
    move(api, incident, "contained")
    rows = api.as_("m.arden").get(f"/api/incidents/{incident}/timeline").json()["events"]
    assert [r["code"] for r in rows] == ["EVT-002", "EVT-001", "EVT-003"]


def test_status_events_are_system_records_not_uncited_claims(api: Api, incident: str) -> None:
    move(api, incident, "contained")
    base = f"/api/incidents/{incident}/timeline"
    timeline = api.as_("m.arden").get(base).json()
    assert (timeline["total"], timeline["uncited"]) == (2, 0)
    assert all(e["system"] and not e["uncited"] for e in timeline["events"])

    own = event(api, incident)
    timeline = api.as_("m.arden").get(base).json()
    assert (timeline["total"], timeline["uncited"]) == (3, 1)
    assert next(e for e in timeline["events"] if e["code"] == own["code"])["system"] is False
    without = api.as_("m.arden").get(base, params={"citations": "without"}).json()
    assert [e["code"] for e in without["events"]] == [own["code"]]
    cites = api.as_("m.arden").get(base, params={"citations": "cites"}).json()
    assert cites["events"] == []
