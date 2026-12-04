import json

import pytest
from cli_support import Cli


@pytest.mark.parametrize(
    ("offset", "seconds"), [("192", 192), ("+3m12s", 192), ("--offset=-1h", -3600), ("45s", 45)]
)
def test_clock_skew_set_show_list_clear(incident_cli: Cli, offset: str, seconds: int) -> None:
    incident_cli("m.arden", "observations", "add", "INC-0001", "host", "fs-fin-01")
    flag = offset if offset.startswith("--") else f"--offset={offset}"
    incident_cli(
        "m.arden",
        "clock-skew",
        "set",
        "INC-0001",
        "HO-001",
        flag,
        "--cite",
        "EV-001",
        "--note",
        "NTP drift",
    )
    shown = json.loads(
        incident_cli("m.arden", "--json", "clock-skew", "show", "INC-0001", "HO-001")
    )
    assert shown["offset_seconds"] == seconds
    assert "HO-001" in incident_cli("m.arden", "clock-skew", "list", "INC-0001")
    assert "Cleared" in incident_cli(
        "m.arden", "clock-skew", "clear", "INC-0001", "HO-001", "--version", "1"
    )


def test_clock_skew_rejects_unreadable_offset(incident_cli: Cli) -> None:
    incident_cli("m.arden", "observations", "add", "INC-0001", "host", "fs-fin-01")
    out = incident_cli.fails(
        "m.arden", "clock-skew", "set", "INC-0001", "HO-001", "--offset=soon", "--cite", "EV-001"
    )
    assert "Cannot read" in out
