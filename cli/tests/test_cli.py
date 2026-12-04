import ast
import json
from pathlib import Path

import pytest
from cli_support import Cli
from support import Api

import imladris.cli


@pytest.fixture
def cli(api: Api) -> Cli:
    api.sign_in("m.arden", "r.lindqvist")
    return Cli(api)


def test_cli_creates_and_lists_incidents(cli: Cli) -> None:
    out = cli(
        "j.okafor",
        "incidents",
        "create",
        "Finance file-server intrusion",
        "--summary",
        "Reported by the SOC",
        "--member",
        "m.arden:analyst",
    )
    assert "INC-0001" in out

    listing = cli("m.arden", "incidents", "list")
    assert "INC-0001" in listing
    assert "Finance file-server intrusion" in listing
    assert "analyst" in listing


def test_cli_manages_membership(cli: Cli) -> None:
    cli("j.okafor", "incidents", "create", "Payroll phishing wave")

    cli("j.okafor", "members", "add", "INC-0001", "r.lindqvist", "--role", "viewer")
    cli("j.okafor", "members", "set-role", "INC-0001", "r.lindqvist", "analyst", "--version", "1")
    members = json.loads(cli("j.okafor", "--json", "members", "list", "INC-0001"))
    assert {m["username"]: m["role"] for m in members} == {
        "j.okafor": "lead",
        "r.lindqvist": "analyst",
    }

    cli("j.okafor", "members", "remove", "INC-0001", "r.lindqvist", "--version", "1")
    assert "r.lindqvist" not in cli("j.okafor", "members", "list", "INC-0001")


def test_cli_reports_api_refusals(cli: Cli) -> None:
    cli("j.okafor", "incidents", "create", "Payroll phishing wave")

    out = cli.fails("j.okafor", "members", "remove", "INC-0001", "j.okafor", "--version", "1")

    assert "409: Last Lead. Make another member Lead first." in out


def test_cli_shows_the_audit_log(cli: Cli) -> None:
    cli("j.okafor", "incidents", "create", "Payroll phishing wave")

    out = cli("j.okafor", "incidents", "audit", "INC-0001")

    assert "j.okafor" in out
    assert "incident" in out
    assert "create" in out


def test_cli_is_a_pure_api_client() -> None:
    root = Path(imladris.cli.__file__).parent
    imported: set[str] = set()
    for path in root.rglob("*.py"):
        for node in ast.walk(ast.parse(path.read_text())):
            if isinstance(node, ast.ImportFrom) and node.module:
                imported.add(node.module)
            elif isinstance(node, ast.Import):
                imported.update(a.name for a in node.names)

    assert not {m for m in imported if m.startswith("imladris.server")}
