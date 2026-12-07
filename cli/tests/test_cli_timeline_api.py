"""The CLI's events, clock-skew and timeline commands against the Laravel API contract."""

import hashlib
import json
from pathlib import Path
from typing import Any

import pytest
from cli_server import Server

from imladris.cli.commands import timeline

BASE = "/api/incidents/INC-0001"
HOST = {"code": "HO-001", "kind": "host", "name": "fs-01"}
SKEW: dict[str, Any] = {
    "code": "CS-001",
    "review_state": "accepted",
    "host": HOST,
    "offset_seconds": 192,
    "label": "+3m12s",
    "note": "",
    "evidence": ["EV-001"],
    "recorded_by": "ann",
    "recorded_at": "2026-12-04T10:00:00Z",
    "version": 4,
}
EVENT: dict[str, Any] = {
    "code": "EVT-001",
    "kind": "authentication",
    "title": "Logon to fs-01",
    "description": "Logon",
    "time": "2026-11-28T02:29:00Z",
    "end_time": None,
    "recorded_time": "2026-11-28T02:25:48Z",
    "precision": "second",
    "original_timestamp": "",
    "source_zone": "UTC",
    "skew": SKEW,
    "other_skew_hosts": [],
    "hosts": [HOST],
    "user_accounts": [],
    "observations": [HOST],
    "threat_actors": [],
    "attack_patterns": ["T1021.001"],
    "software": ["S0154"],
    "author": "ann",
    "author_kind": "human",
    "recorded_at": "2026-12-04T10:00:00Z",
    "citation_count": 1,
    "uncited": False,
    "review_state": "accepted",
    "version": 3,
}
DETAIL: dict[str, Any] = {
    **EVENT,
    "cited_by": ["FD-001"],
    "citations": [
        {
            "id": "c1c1",
            "evidence": "EV-001",
            "evidence_title": "Log",
            "stance": "supports",
            "locator": "line 4",
            "excerpt": "",
            "cited_by": "ann",
            "cited_at": "2026-12-04T10:00:00Z",
            "restricted": False,
            "version": 2,
        }
    ],
}
TIMELINE: dict[str, Any] = {
    "total": 2,
    "matched": 1,
    "uncited": 0,
    "columns": [{"key": "time", "label": "Time"}, {"key": "event", "label": "Event"}],
    "available_columns": [],
    "events": [EVENT],
}
FILTER: dict[str, Any] = {
    "id": "f1f1",
    "name": "Cited only",
    "filters": {},
    "columns": ["time", "event"],
    "saved_by": "ann",
    "saved_at": "2026-12-04T10:00:00Z",
    "version": 5,
}


def test_event_show_prints_version_citation_ids_and_the_skew() -> None:
    server = Server((200, DETAIL))
    code, out = server.run("events", "show", "INC-0001", "EVT-001")
    assert code == 0, out
    assert "Version      3" in out
    assert "Clock Skew   +3m12s on HO-001" in out
    assert "Cited by     FD-001" in out
    assert "Attack Patterns T1021.001" in out
    assert "Software S0154" in out
    assert "c1c1" in out


def test_event_add_sends_the_links_and_citations() -> None:
    server = Server((201, DETAIL))
    code, out = server.run(
        "events",
        "add",
        "INC-0001",
        "2026-11-28T02:25:48Z",
        "--title",
        "Logon to fs-01",
        "--observation",
        "HO-001",
        "--threat-actor",
        "TA-001",
        "--attack-pattern",
        "T1021.001",
        "--software",
        "S0154",
        "--cite",
        "EV-001",
    )
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/events"
    assert server.sent()["title"] == "Logon to fs-01"
    assert "description" not in server.sent()
    assert server.sent()["observations"] == ["HO-001"]
    assert server.sent()["threat_actors"] == ["TA-001"]
    assert server.sent()["citations"] == [{"evidence": "EV-001", "locator": "", "excerpt": ""}]
    assert server.sent()["attack_patterns"] == ["T1021.001"]
    assert server.sent()["software"] == ["S0154"]


def test_event_add_needs_a_title_and_reads_a_description_file(tmp_path: Path) -> None:
    server = Server((201, DETAIL))
    code, _ = server.run("events", "add", "INC-0001", "2026-11-28T02:25:48Z")
    assert code == 2
    note = tmp_path / "d.md"
    note.write_text("- one\n- two\n", encoding="utf-8")
    code, out = server.run(
        "events",
        "add",
        "INC-0001",
        "2026-11-28T02:25:48Z",
        "--title",
        "T",
        "--description",
        f"@{note}",
    )
    assert code == 0, out
    assert server.sent()["description"] == "- one\n- two\n"


def test_event_edit_sends_the_title() -> None:
    server = Server((200, DETAIL))
    code, out = server.run(
        "events", "edit", "INC-0001", "EVT-001", "--version", "3", "--title", "New"
    )
    assert code == 0, out
    assert server.sent() == {"title": "New", "version": 3}


def test_event_show_leads_with_the_title() -> None:
    out = Server((200, DETAIL)).run("events", "show", "INC-0001", "EVT-001")[1]
    assert out.splitlines()[1] == "Logon to fs-01"
    assert "Logon\n" in out


def test_timeline_table_has_a_title_column() -> None:
    tl = {
        **TIMELINE,
        "columns": [{"key": "event", "label": "Event"}, {"key": "title", "label": "Title"}],
    }
    out = Server((200, tl)).run("timeline", "show", "INC-0001")[1]
    assert "Logon to fs-01" in out


def test_event_edit_and_delete_need_the_version() -> None:
    server = Server((200, DETAIL), (204, None))
    code, _ = server.run("events", "edit", "INC-0001", "EVT-001", "--description", "x")
    assert code == 2
    code, _ = server.run("events", "delete", "INC-0001", "EVT-001")
    assert code == 2
    assert server.requests == []

    code, out = server.run(
        "events", "edit", "INC-0001", "EVT-001", "--version", "3", "--description", "Better"
    )
    assert code == 0, out
    assert server.requests[0].method == "PATCH"
    assert server.sent() == {"description": "Better", "version": 3}

    code, out = server.run("events", "delete", "INC-0001", "EVT-001", "--version", "3")
    assert code == 0, out
    assert server.requests[1].url.params["version"] == "3"
    assert "Removed EVT-001" in out


def test_stale_event_edit_prints_the_current_event() -> None:
    server = Server((409, {"message": "The record changed", "current": EVENT}))
    code, out = server.run(
        "events", "edit", "INC-0001", "EVT-001", "--version", "1", "--description", "x"
    )
    assert code == 1
    assert "The record changed" in out
    assert '"version": 3' in out


def test_event_cite_and_uncite() -> None:
    citation = DETAIL["citations"][0]
    server = Server((201, citation), (204, None))
    code, out = server.run("events", "cite", "INC-0001", "EVT-001", "EV-001", "--stance", "refutes")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/events/EVT-001/citations"
    assert server.sent() == {
        "evidence": "EV-001",
        "stance": "refutes",
        "locator": "",
        "excerpt": "",
    }

    code, out = server.run("events", "uncite", "INC-0001", "EVT-001", "c1c1", "--version", "2")
    assert code == 0, out
    assert server.requests[1].url.path == f"{BASE}/events/EVT-001/citations/c1c1"
    assert server.requests[1].url.params["version"] == "2"


def test_clock_skew_set_show_and_clear_with_a_version() -> None:
    server = Server((200, SKEW), (200, SKEW), (204, None))
    code, out = server.run(
        "clock-skew", "set", "INC-0001", "HO-001", "--offset=+3m12s", "--cite", "EV-001"
    )
    assert code == 0, out
    assert server.requests[0].method == "PUT"
    assert server.requests[0].url.path == f"{BASE}/hosts/HO-001/clock-skew"
    assert server.sent()["offset_seconds"] == 192

    code, out = server.run("clock-skew", "show", "INC-0001", "HO-001")
    assert code == 0, out
    assert "v4" in out

    code, out = server.run("clock-skew", "clear", "INC-0001", "HO-001")
    assert code == 2, out
    code, out = server.run("clock-skew", "clear", "INC-0001", "HO-001", "--version", "4")
    assert code == 0, out
    assert server.requests[2].url.params["version"] == "4"


def test_timeline_show_sends_repeated_lists_and_the_window() -> None:
    server = Server((200, TIMELINE))
    code, out = server.run(
        "timeline",
        "show",
        "INC-0001",
        "--host",
        "HO-001",
        "--host",
        "HO-002",
        "--review-state",
        "accepted",
        "--kind",
        "authentication",
        "--kind",
        "network",
        "--from",
        "2026-11-28T02:00:00Z",
        "--columns",
        "event,time",
        "--citations",
        "cites",
        "--attack-pattern",
        "t1021",
    )
    assert code == 0, out
    url = server.requests[0].url
    assert url.path == f"{BASE}/timeline"
    assert url.params.get_list("host") == ["HO-001", "HO-002"]
    assert url.params.get_list("review_state") == ["accepted"]
    assert url.params.get_list("kind") == ["authentication", "network"]
    assert url.params["from"] == "2026-11-28T02:00:00Z"
    assert url.params.get_list("columns") == ["event", "time"]
    assert url.params["citations"] == "cites"
    assert url.params["attack_pattern"] == "t1021"
    assert "1 of 2 Events, 0 without Evidence" in out
    assert "2026-11-28 02:29 UTC (+3m12s)" in out


def test_saved_filters_update_and_delete_send_versions() -> None:
    server = Server((200, [FILTER]), (200, {**FILTER, "version": 6}), (200, [FILTER]), (204, None))
    code, out = server.run(
        "timeline",
        "filters",
        "update",
        "INC-0001",
        "cited only",
        "--version",
        "5",
        "--host",
        "HO-001",
    )
    assert code == 0, out
    assert server.requests[1].method == "PUT"
    assert server.requests[1].url.path == f"{BASE}/timeline/filters/f1f1"
    assert server.sent(1) == {"name": "Cited only", "version": 5, "filters": {"host": ["HO-001"]}}

    code, out = server.run("timeline", "filters", "delete", "INC-0001", "Cited only")
    assert code == 0, out
    assert server.requests[3].url.params["version"] == "5"


@pytest.fixture
def quick(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(timeline, "POLL_SECONDS", 0)


JOB: dict[str, Any] = {
    "id": "e1e1",
    "format": "csv",
    "status": "queued",
    "sha256": None,
    "size_bytes": None,
    "event_count": None,
    "error": None,
    "exported_by": "ann",
    "requested_at": "2026-12-04T10:00:00Z",
    "finished_at": None,
    "version": 1,
}


def _done(content: bytes) -> dict[str, Any]:
    return {
        **JOB,
        "status": "succeeded",
        "sha256": hashlib.sha256(content).hexdigest(),
        "size_bytes": len(content),
        "event_count": 1,
    }


def test_export_follows_the_job_then_downloads_and_checks_the_hash(
    quick: None, tmp_path: Any
) -> None:
    content = b"Time,Event\r\n"
    server = Server(
        (202, JOB), (200, {**JOB, "status": "running"}), (200, _done(content)), (200, content)
    )
    target = tmp_path / "out.csv"
    code, out = server.run(
        "timeline",
        "export",
        "INC-0001",
        "--format",
        "csv",
        "--host",
        "HO-001",
        "--original",
        "--no-proposed",
        "--output",
        str(target),
    )
    assert code == 0, out
    assert server.requests[0].method == "POST"
    assert server.requests[0].url.path == f"{BASE}/timeline/exports"
    assert server.sent() == {
        "format": "csv",
        "filters": {"host": ["HO-001"]},
        "include_original": True,
        "include_citations": True,
        "include_proposed": False,
    }
    assert server.requests[1].url.path == f"{BASE}/timeline/exports/e1e1"
    assert server.requests[3].url.path == f"{BASE}/timeline/exports/e1e1/download"
    assert target.read_bytes() == content
    assert hashlib.sha256(content).hexdigest() in out


def test_export_refuses_a_file_that_does_not_match_the_recorded_hash(
    quick: None, tmp_path: Any
) -> None:
    server = Server((202, _done(b"real")), (200, b"tampered"))
    target = tmp_path / "out.csv"
    code, out = server.run(
        "timeline", "export", "INC-0001", "--format", "csv", "--output", str(target)
    )
    assert code == 1
    assert "does not match" in out
    assert not target.exists()


def test_export_reports_a_failed_job(quick: None) -> None:
    server = Server((202, JOB), (200, {**JOB, "status": "failed", "error": "The export stopped"}))
    code, out = server.run("timeline", "export", "INC-0001", "--format", "pdf")
    assert code == 1
    assert "Export failed: The export stopped" in out


def test_exports_lists_status_and_hash() -> None:
    server = Server((200, [_done(b"x")]))
    code, out = server.run("timeline", "exports", "INC-0001")
    assert code == 0, out
    assert "succeeded" in out
    assert hashlib.sha256(b"x").hexdigest() in out


def test_timeline_show_saved_starts_from_a_saved_filter() -> None:
    saved = {**FILTER, "filters": {"host": ["HO-001"]}}
    server = Server((200, [saved]), (200, TIMELINE))
    server.ok("timeline", "show", "INC-0001", "--saved", "cited only")
    assert server.requests[0].url.path == f"{BASE}/timeline/filters"
    assert server.requests[1].url.params.get_list("host") == ["HO-001"]
    assert Server().run("timeline", "show", "INC-0001", "--filter", "x")[0] != 0


def test_events_list_sends_the_filter_flags_and_server_side_paging() -> None:
    server = Server((200, {**TIMELINE, "matched": 5}))
    code, out = server.run(
        "events", "list", "INC-0001", "--filter", "tag:phishing -state:rejected",
        "--host", "HO-001", "--kind", "network", "--citations", "without",
        "--limit", "1", "--offset", "2",
    )  # fmt: skip
    assert code == 0, out
    url = server.requests[0].url
    assert url.path == f"{BASE}/timeline"
    assert url.params["filter"] == "tag:phishing -state:rejected"
    assert url.params.get_list("host") == ["HO-001"]
    assert url.params["kind"] == "network"
    assert url.params["citations"] == "without"
    assert url.params["limit"] == "1"
    assert url.params["offset"] == "2"
    assert "EVT-001" in out
    assert "3-3 of 5 matching Events" in out


def test_events_list_json_is_the_documented_page() -> None:
    code, out = Server((200, TIMELINE)).run("--json", "events", "list", "INC-0001")
    assert code == 0, out
    page = json.loads(out)
    assert sorted(page) == ["events", "limit", "matched", "offset", "total"]
    assert page["events"][0]["code"] == "EVT-001"


def test_event_add_sends_actor_basis_confidence_and_link_roles() -> None:
    server = Server((201, DETAIL))
    code, out = server.run(
        "events",
        "add",
        "INC-0001",
        "2026-11-28T02:25:48Z",
        "--title",
        "Login from 203.0.113.77",
        "--actor",
        "attacker",
        "--basis",
        "measured",
        "--confidence",
        "80",
        "--source",
        "IP-001",
        "--target",
        "HO-001",
        "--target",
        "HO-002",
    )
    assert code == 0, out
    sent = server.sent()
    assert sent["actor_side"] == "attacker"
    assert sent["basis"] == "measured"
    assert sent["confidence"] == 80
    assert sent["sources"] == ["IP-001"]
    assert sent["targets"] == ["HO-001", "HO-002"]


def test_event_add_leaves_out_unset_actor_basis_and_confidence() -> None:
    server = Server((201, DETAIL))
    code, out = server.run("events", "add", "INC-0001", "2026-11-28T02:25:48Z", "--title", "T")
    assert code == 0, out
    assert not {"actor_side", "basis", "confidence"} & server.sent().keys()
    assert server.sent()["sources"] == []


def test_event_edit_sends_only_given_fields_and_clears_confidence() -> None:
    server = Server((200, DETAIL), (200, DETAIL))
    edit = ("events", "edit", "INC-0001", "EVT-001", "--version", "3")
    code, out = server.run(*edit, "--actor", "responder", "--source", "HO-001")
    assert code == 0, out
    assert server.sent() == {"actor_side": "responder", "sources": ["HO-001"], "version": 3}

    code, out = server.run(*edit, "--no-confidence")
    assert code == 0, out
    assert server.sent(1) == {"confidence": None, "version": 3}

    code, _ = server.run(*edit, "--confidence", "101")
    assert code == 2
    code, _ = server.run(*edit, "--confidence", "5", "--no-confidence")
    assert code != 0
    assert len(server.requests) == 2


def test_event_show_prints_actor_basis_confidence_and_roles() -> None:
    ip = {"code": "IP-001", "kind": "ip_address", "name": "203.0.113.77"}
    detail = {
        **DETAIL,
        "actor_side": "attacker",
        "basis": "measured",
        "confidence": 80,
        "sources": [ip],
        "targets": [HOST],
    }
    out = Server((200, detail)).run("events", "show", "INC-0001", "EVT-001")[1]
    assert "Known        actor attacker, basis measured, confidence 80" in out
    assert "Sources      IP-001 203.0.113.77" in out
    assert "Targets      HO-001 fs-01" in out


def test_timeline_show_sends_actor_basis_facts_and_the_filter() -> None:
    ip = {"code": "IP-001", "kind": "ip_address", "name": "203.0.113.77"}
    event = {**EVENT, "actor_side": "attacker", "basis": "measured", "confidence": 80}
    columns = [{"key": k, "label": k} for k in ("time", "actor_side", "basis", "confidence")]
    columns += [{"key": "source", "label": "source"}, {"key": "target", "label": "target"}]
    page = {
        **TIMELINE,
        "columns": columns,
        "events": [{**event, "sources": [ip], "targets": [HOST]}],
    }
    server = Server((200, page))
    code, out = server.run(
        "timeline",
        "show",
        "INC-0001",
        "--actor",
        "attacker",
        "--actor",
        "unknown",
        "--basis",
        "measured",
        "--facts",
        "--filter",
        "confidence:>=70 source:IP-001",
        "--columns",
        "actor_side,basis,confidence,source,target",
    )
    assert code == 0, out
    params = server.requests[0].url.params
    assert params.get_list("actor_side") == ["attacker", "unknown"]
    assert params.get_list("basis") == ["measured"]
    assert params["facts"] == "1"
    assert params["filter"] == "confidence:>=70 source:IP-001"
    assert params.get_list("columns") == ["actor_side", "basis", "confidence", "source", "target"]
    for shown in ("attacker", "measured", "80", "203.0.113.77", "fs-01"):
        assert shown in out


def test_timeline_show_leaves_facts_out_unless_asked() -> None:
    server = Server((200, TIMELINE))
    assert server.run("timeline", "show", "INC-0001")[0] == 0
    assert "facts" not in server.requests[0].url.params


def test_saved_filters_and_exports_carry_actor_basis_facts_and_the_filter(
    quick: None, tmp_path: Any
) -> None:
    content = b"Time\r\n"
    server = Server((201, FILTER), (202, _done(content)), (200, content))
    flags = ("--actor", "responder", "--basis", "inferred", "--facts", "--filter", "target:HO-001")
    code, out = server.run("timeline", "filters", "save", "INC-0001", "Responders", *flags)
    assert code == 0, out
    expected = {
        "actor_side": ["responder"],
        "basis": ["inferred"],
        "facts": True,
        "filter": "target:HO-001",
    }
    assert server.sent()["filters"] == expected

    code, out = server.run(
        "timeline",
        "export",
        "INC-0001",
        "--format",
        "csv",
        *flags,
        "--columns",
        "actor_side",
        "--output",
        str(tmp_path / "t.csv"),
    )
    assert code == 0, out
    assert server.sent(1)["filters"] == expected
    assert server.sent(1)["columns"] == ["actor_side"]


def test_events_list_sends_actor_basis_facts_and_shows_them() -> None:
    event = {**EVENT, "actor_side": "responder", "basis": "owner-stated"}
    server = Server((200, {**TIMELINE, "events": [event]}))
    code, out = server.run(
        "events", "list", "INC-0001", "--actor", "responder", "--basis", "owner-stated", "--facts"
    )
    assert code == 0, out
    params = server.requests[0].url.params
    assert params.get_list("actor_side") == ["responder"]
    assert params.get_list("basis") == ["owner-stated"]
    assert params["facts"] == "1"
    assert "ACTOR" in out
    assert "responder" in out
    assert "owner-stated" in out
