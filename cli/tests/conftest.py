import json
from pathlib import Path

import pytest
from cli_support import Cli
from reference_data_support import BUNDLE
from support import Api


@pytest.fixture
def incident_cli(api: Api, tmp_path: Path) -> Cli:
    """INC-0001 with analyst m.arden, EV-001 and imported Reference Data, driven through the CLI."""
    api.sign_in("m.arden")
    api.sign_in("r.lindqvist")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion", "--member", "m.arden:analyst")
    bundle = tmp_path / "bundle.json"
    bundle.write_text(json.dumps(BUNDLE))
    runner("j.okafor", "reference-data", "import", str(bundle))
    log = tmp_path / "a.log"
    log.write_text("line1\nline2\n")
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
    )
    return runner
