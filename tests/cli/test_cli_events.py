import hashlib
import json
from pathlib import Path

import pytest
from cli_support import Cli
from reference_data_support import load_patterns
from support import Api


@pytest.fixture
def cli(api: Api, tmp_path: Path) -> Cli:
    api.sign_in("m.arden")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion", "--member", "m.arden:analyst")
    load_patterns(api, "T1021.001")
    runner("m.arden", "observations", "add", "INC-0001", "host", "fs-fin-01")
    log = tmp_path / "a.log"
    log.write_bytes(b"x\n")
    runner(
        "m.arden",
        "evidence",
        "add",
        "INC-0001",
        str(log),
        "--title",
        "Log",
        "--source",
        "fw-edge-02",
        "--method",
        "Exported from the console",
        "--collected-at",
        "2026-11-29T01:12:00Z",
    )
    return runner


def test_events_clock_skew_and_timeline(cli: Cli) -> None:
    assert "Recorded Clock Skew" in cli(
        "m.arden",
        "clock-skew",
        "set",
        "INC-0001",
        "HO-001",
        "--offset",
        "+3m12s",
        "--cite",
        "EV-001",
    )
    assert "+3m12s" in cli("m.arden", "clock-skew", "show", "INC-0001", "HO-001")
    assert "HO-001" in cli("m.arden", "clock-skew", "list", "INC-0001")
    out = cli(
        "m.arden",
        "events",
        "add",
        "INC-0001",
        "2026-11-28T02:25:48Z",
        "Logon",
        "--observation",
        "HO-001",
        "--kind",
        "authentication",
        "--cite",
        "EV-001",
        "--original",
        "02:25:48 local",
        "--attack-pattern",
        "T1021.001",
    )
    assert "EVT-002" in out
    cli("m.arden", "events", "add", "INC-0001", "2026-11-28T03:00:00Z", "Second, uncited")
    shown = cli("m.arden", "events", "show", "INC-0001", "EVT-002")
    assert "+3m12s" in shown
    assert "02:29" in shown
    assert "EV-001" in shown

    tl = cli("m.arden", "timeline", "show", "INC-0001", "--citations", "without")
    assert "1 of 3 Events" in tl
    assert "EVT-003" in tl
    assert "EVT-002" not in tl
    data = json.loads(cli("m.arden", "--json", "timeline", "show", "INC-0001", "--host", "HO-001"))
    assert [e["code"] for e in data["events"]] == ["EVT-002"]

    cli("m.arden", "events", "edit", "INC-0001", "EVT-003", "--description", "Renamed")
    assert "Renamed" in cli("m.arden", "timeline", "show", "INC-0001", "--columns", "description")
    cli("m.arden", "events", "delete", "INC-0001", "EVT-003")
    assert "2 of 2 Events" in cli("m.arden", "timeline", "show", "INC-0001")
    cli("m.arden", "clock-skew", "clear", "INC-0001", "HO-001")


def test_saved_filters_and_export(cli: Cli, tmp_path: Path) -> None:
    cli("m.arden", "events", "add", "INC-0001", "2026-11-28T02:25:48Z", "Logon", "--cite", "EV-001")
    cli(
        "m.arden",
        "timeline",
        "filters",
        "save",
        "INC-0001",
        "Cited only",
        "--citations",
        "cites",
        "--columns",
        "description,author",
    )
    assert "Cited only" in cli("m.arden", "timeline", "filters", "list", "INC-0001")
    shown = cli("m.arden", "timeline", "show", "INC-0001", "--filter", "cited only")
    assert "Author" in shown
    assert "Precision" not in shown

    target = tmp_path / "out.csv"
    out = cli(
        "m.arden",
        "timeline",
        "export",
        "INC-0001",
        "--format",
        "csv",
        "--filter",
        "Cited only",
        "--output",
        str(target),
    )
    digest = hashlib.sha256(target.read_bytes()).hexdigest()
    assert digest in out
    assert target.read_text().splitlines()[0] == "Time,Description,Author"
    assert digest in cli("m.arden", "timeline", "exports", "INC-0001")
    for fmt in ("json", "stix", "pdf"):
        cli(
            "m.arden",
            "timeline",
            "export",
            "INC-0001",
            "--format",
            fmt,
            "--output",
            str(tmp_path / fmt),
        )
    assert (tmp_path / "pdf").read_bytes().startswith(b"%PDF")

    cli("m.arden", "timeline", "filters", "delete", "INC-0001", "Cited only")
    assert "No saved filter" in cli.fails(
        "m.arden", "timeline", "show", "INC-0001", "--filter", "Cited only"
    )


def test_clock_skew_offset_forms(cli: Cli) -> None:
    for offset, label in (("192", "+3m12s"), ("-1h", "-1h"), ("+45s", "+45s")):
        out = cli(
            "m.arden",
            "clock-skew",
            "set",
            "INC-0001",
            "HO-001",
            f"--offset={offset}",
            "--cite",
            "EV-001",
        )
        assert label in out
    assert "Cannot read" in cli.fails(
        "m.arden", "clock-skew", "set", "INC-0001", "HO-001", "--offset=soon", "--cite", "EV-001"
    )


def test_incident_status_and_cited_events(cli: Cli) -> None:
    cli("m.arden", "events", "add", "INC-0001", "2026-11-28T02:25:48Z", "Logon", "--cite", "EV-001")
    cli("m.arden", "findings", "add", "INC-0001", "Initial access")
    assert "now cites EVT-002" in cli(
        "m.arden", "findings", "cite", "INC-0001", "FD-001", "EVT-002"
    )
    shown = cli("j.okafor", "incident-status", "show", "INC-0001")
    assert "open" in shown
    assert "next: contained" in shown
    out = cli(
        "j.okafor", "incident-status", "set", "INC-0001", "contained", "--note", "Host isolated"
    )
    assert "now contained" in out
    assert "Host isolated" in cli("j.okafor", "incident-status", "show", "INC-0001")
    assert "Incident Status changed" in cli("j.okafor", "timeline", "show", "INC-0001")
    for phase in ("eradicated", "recovered", "closed"):
        cli("j.okafor", "incident-status", "set", "INC-0001", phase, "--note", "done")
    assert "read-only" in cli("j.okafor", "incident-status", "show", "INC-0001")
    assert "reopened" in cli("j.okafor", "incident-status", "reopen", "INC-0001", "--note", "Again")
