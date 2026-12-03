import ast
import json
from pathlib import Path

import pytest
from support import Api
from typer.testing import CliRunner

import imladris.cli
from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State


class Cli:
    def __init__(self, api: Api) -> None:
        self.api = api
        self.runner = CliRunner()

    def __call__(self, user: str, *args: str) -> str:
        client = self.api.as_(user)
        result = self.runner.invoke(
            app, list(args), obj=State(api_factory=lambda *_: CliApi(client))
        )
        assert result.exit_code == 0, result.output
        return result.output

    def fails(self, user: str, *args: str) -> str:
        client = self.api.as_(user)
        result = self.runner.invoke(
            app, list(args), obj=State(api_factory=lambda *_: CliApi(client))
        )
        assert result.exit_code == 1
        return result.output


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
    cli("j.okafor", "members", "set-role", "INC-0001", "r.lindqvist", "analyst")
    members = json.loads(cli("j.okafor", "--json", "members", "list", "INC-0001"))
    assert {m["username"]: m["role"] for m in members} == {
        "j.okafor": "lead",
        "r.lindqvist": "analyst",
    }

    cli("j.okafor", "members", "remove", "INC-0001", "r.lindqvist")
    assert "r.lindqvist" not in cli("j.okafor", "members", "list", "INC-0001")


def test_cli_reports_api_refusals(cli: Cli) -> None:
    cli("j.okafor", "incidents", "create", "Payroll phishing wave")

    out = cli.fails("j.okafor", "members", "remove", "INC-0001", "j.okafor")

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
