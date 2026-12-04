"""`imladris parse kev`: the CISA KEV catalogue to a STIX 2.1 bundle of Vulnerabilities."""

import json
import uuid
from pathlib import Path

from typer.testing import CliRunner

from imladris.cli.main import app
from imladris.cli.parsers import kev

FIXTURES = Path(__file__).parents[2] / "tests/Fixtures/reference"
SAMPLE = FIXTURES / "kev-sample.json"
runner = CliRunner()


def test_matches_the_bundle_the_server_command_writes() -> None:
    expected = json.loads((FIXTURES / "kev-sample.stix.json").read_text())

    assert kev.convert(SAMPLE.read_bytes()) == expected


def test_keeps_only_entries_with_a_cve_id() -> None:
    bundle = kev.convert(SAMPLE.read_bytes())

    assert [o["name"] for o in bundle["objects"]] == ["CVE-2026-139934", "CVE-2024-10441"]


def test_ids_are_stable_across_runs() -> None:
    namespace = uuid.uuid5(uuid.UUID("00abedb4-aa42-466c-9c01-fed23315a9b7"), "imladris")
    first = kev.convert(SAMPLE.read_bytes())

    assert first == kev.convert(SAMPLE.read_bytes())
    assert (
        first["objects"][0]["id"]
        == f"vulnerability--{uuid.uuid5(namespace, 'vulnerability|CVE-2026-139934')}"
    )


def test_writes_the_bundle_to_a_file(tmp_path: Path) -> None:
    out = tmp_path / "kev.stix.json"

    result = runner.invoke(app, ["parse", "kev", str(SAMPLE), "-o", str(out)])

    assert result.exit_code == 0, result.output
    assert "Wrote 2 Vulnerabilities" in result.output
    assert json.loads(out.read_text())["type"] == "bundle"


def test_refuses_a_file_that_is_not_the_catalogue(tmp_path: Path) -> None:
    other = tmp_path / "other.json"
    other.write_text('{"type": "bundle"}')

    result = runner.invoke(app, ["parse", "kev", str(other)])

    assert result.exit_code == 1
    assert "not the CISA KEV catalogue" in result.output
