import json

import pytest
from cli_support import Cli
from support import Api


@pytest.fixture
def cli(api: Api, tmp_path_factory: pytest.TempPathFactory) -> Cli:
    api.sign_in("m.arden")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion", "--member", "m.arden:analyst")
    log = tmp_path_factory.mktemp("ev") / "a.log"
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


def test_add_cite_show_list_and_unsupported(cli: Cli) -> None:
    out = cli(
        "m.arden",
        "findings",
        "add",
        "INC-0001",
        "Initial access via VPN",
        "--confidence",
        "high",
        "--cite",
        "EV-001",
    )
    assert "FD-001" in out
    assert "supported" in out
    cli("m.arden", "findings", "add", "INC-0001", "Exfiltration with rclone")
    cli("m.arden", "findings", "cite", "INC-0001", "FD-002", "FD-001", "--locator", "see timeline")

    shown = cli("m.arden", "findings", "show", "INC-0001", "FD-002")
    assert "FD-001" in shown
    assert "no Evidence" not in shown

    cli("m.arden", "findings", "add", "INC-0001", "Bare claim")
    unsupported = cli("m.arden", "findings", "list", "INC-0001", "--support", "unsupported")
    assert "FD-003" in unsupported
    assert "FD-001" not in unsupported
    assert "cites nothing" in unsupported

    data = json.loads(cli("m.arden", "--json", "findings", "show", "INC-0001", "FD-001"))
    assert data["supported"] is True
    assert data["cited_by"][0]["code"] == "FD-002"


def test_edit_uncite_and_delete(cli: Cli) -> None:
    cli("m.arden", "findings", "add", "INC-0001", "Claim", "--cite", "EV-001")
    cli(
        "m.arden",
        "findings",
        "edit",
        "INC-0001",
        "FD-001",
        "--version",
        "1",
        "--statement",
        "Better claim",
    )
    shown = json.loads(cli("m.arden", "--json", "findings", "show", "INC-0001", "FD-001"))
    assert shown["statement"] == "Better claim"
    cite_id = shown["citations"][0]["id"]
    cli("m.arden", "findings", "uncite", "INC-0001", "FD-001", cite_id, "--version", "1")
    assert "cites nothing" in cli("m.arden", "findings", "show", "INC-0001", "FD-001")
    cli("m.arden", "findings", "delete", "INC-0001", "FD-001", "--version", "2")
    assert "FD-001" not in cli("m.arden", "findings", "list", "INC-0001")
