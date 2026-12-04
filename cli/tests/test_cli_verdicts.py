import json

from cli_support import Cli


def _ip(cli: Cli) -> None:
    cli("m.arden", "observations", "add", "INC-0001", "ip", "185.220.101.47")


def test_verdict_needs_a_citation_and_lists_by_verdict(incident_cli: Cli) -> None:
    _ip(incident_cli)
    assert "--cite" in incident_cli.fails(
        "m.arden", "verdicts", "add", "INC-0001", "IP-001", "malicious"
    )
    made = incident_cli(
        "m.arden", "verdicts", "add", "INC-0001", "IP-001", "malicious", "--cite", "EV-001:line 1"
    )
    assert "VD-001" in made
    assert "VD-001" in incident_cli(
        "m.arden", "verdicts", "list", "INC-0001", "--verdict", "malicious"
    )
    assert "VD-001" not in incident_cli(
        "m.arden", "verdicts", "list", "INC-0001", "--verdict", "benign"
    )


def test_verdict_cite_uncite_and_delete(incident_cli: Cli) -> None:
    _ip(incident_cli)
    incident_cli(
        "m.arden", "verdicts", "add", "INC-0001", "IP-001", "suspicious", "--cite", "EV-001"
    )
    cited = incident_cli(
        "m.arden", "verdicts", "cite", "INC-0001", "VD-001", "EV-001", "--stance", "refutes"
    )
    assert "VD-001 now cites EV-001 (refutes)" in cited
    shown = json.loads(incident_cli("m.arden", "--json", "verdicts", "show", "INC-0001", "VD-001"))
    refuting = next(c for c in shown["citations"] if c["stance"] == "refutes")
    assert "Withdrew Citation" in incident_cli(
        "m.arden", "verdicts", "uncite", "INC-0001", "VD-001", refuting["id"], "--version", "1"
    )
    deleted = json.loads(
        incident_cli(
            "m.arden", "--json", "verdicts", "delete", "INC-0001", "VD-001", "--version", "1"
        )
    )
    assert deleted == {"deleted": "VD-001"}


def test_stance_and_confidence_are_validated_at_the_boundary(incident_cli: Cli) -> None:
    _ip(incident_cli)
    base = ("m.arden", "verdicts", "add", "INC-0001", "IP-001", "malicious", "--cite", "EV-001")
    assert "none, low, med, high" in incident_cli.fails_usage(*base, "--confidence", "certain")
    assert "none, low, med, high" in incident_cli.fails_usage(*base, "--confidence", "101")
    assert "VD-001" in incident_cli(*base, "--confidence", "high")
    shown = json.loads(incident_cli("m.arden", "--json", "verdicts", "show", "INC-0001", "VD-001"))
    assert shown["confidence"] == 85
    cite = ("m.arden", "verdicts", "cite", "INC-0001", "VD-001", "EV-001")
    assert "supports" in incident_cli.fails_usage(*cite, "--stance", "maybe")
