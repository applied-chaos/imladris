import json

from cli_support import Cli


def test_members_json_remove_and_last_lead_guard(incident_cli: Cli) -> None:
    incident_cli("j.okafor", "members", "add", "INC-0001", "r.lindqvist")
    roles = {
        m["username"]: m["role"]
        for m in json.loads(incident_cli("j.okafor", "--json", "members", "list", "INC-0001"))
    }
    assert roles["r.lindqvist"] == "analyst"
    assert "Removed r.lindqvist" in incident_cli(
        "j.okafor", "members", "remove", "INC-0001", "r.lindqvist", "--version", "1"
    )
    assert "Last Lead" in incident_cli.fails(
        "j.okafor", "members", "remove", "INC-0001", "j.okafor", "--version", "1"
    )
    incident_cli.fails_usage("j.okafor", "members", "add", "INC-0001", "x", "--role", "boss")
