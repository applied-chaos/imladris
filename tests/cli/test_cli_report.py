import hashlib
import json
from pathlib import Path

from cli_support import Cli
from report_support import scenario
from support import Api

from imladris.server.features.imports.bundle import BUNDLE_VERSION


def test_show_export_and_approve_the_report(api: Api, incident: str, tmp_path: Path) -> None:
    scenario(api, incident)
    cli = Cli(api)

    shown = cli("m.arden", "report", "show", incident)
    assert "draft 1" in shown
    assert "FD-001" in shown
    assert "FD-002" in shown
    assert "unsupported" in shown

    out = tmp_path / "report.md"
    wrote = cli(
        "m.arden", "report", "export", incident, "--format", "markdown", "--output", str(out)
    )
    assert hashlib.sha256(out.read_bytes()).hexdigest() in wrote
    assert "[^1]" in out.read_text()

    bundle = tmp_path / "incident.json"
    cli.fails("m.arden", "report", "export", incident, "--format", "json", "--output", str(bundle))
    cli("j.okafor", "report", "export", incident, "--format", "json", "--output", str(bundle))
    assert json.loads(bundle.read_text())["bundle_version"] == BUNDLE_VERSION

    cli.fails("m.arden", "report", "approve", incident)
    assert "approved v1" in cli("j.okafor", "report", "approve", incident)
