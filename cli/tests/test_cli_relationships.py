import json

from cli_support import Cli


def _pair(cli: Cli) -> None:
    cli("m.arden", "observations", "add", "INC-0001", "host", "fs-fin-01")
    cli("m.arden", "observations", "add", "INC-0001", "ip", "10.0.0.9")


def test_relationship_add_list_show_cite_delete(incident_cli: Cli) -> None:
    _pair(incident_cli)
    made = incident_cli(
        "m.arden",
        "relationships",
        "add",
        "INC-0001",
        "HO-001",
        "communicates-with",
        "IP-001",
        "--confidence",
        "med",
        "--cite",
        "EV-001",
        "--stance",
        "supports",
        "--locator",
        "line 2",
    )
    assert "RL-001" in made
    assert "communicates-with" in incident_cli("m.arden", "relationships", "list", "INC-0001")
    shown = incident_cli("m.arden", "relationships", "show", "INC-0001", "RL-001")
    assert "line 2" in shown
    cited = incident_cli(
        "m.arden", "relationships", "cite", "INC-0001", "RL-001", "EV-001", "--stance", "refutes"
    )
    assert "RL-001 now cites EV-001 (refutes)" in cited
    deleted = json.loads(
        incident_cli(
            "m.arden", "--json", "relationships", "delete", "INC-0001", "RL-001", "--version", "1"
        )
    )
    assert deleted == {"deleted": "RL-001"}


def test_relationship_rejects_bad_stance_and_confidence(incident_cli: Cli) -> None:
    _pair(incident_cli)
    base = ("m.arden", "relationships", "add", "INC-0001", "HO-001", "communicates-with", "IP-001")
    assert "supports" in incident_cli.fails_usage(*base, "--stance", "maybe")
    assert "none, low, med, high" in incident_cli.fails_usage(*base, "--confidence", "sure")
