import json

from cli_support import Cli


def test_reference_data_browse_edit_and_propose(incident_cli: Cli) -> None:
    assert "T1110.003" in incident_cli("m.arden", "reference-data", "list", "attack_pattern")
    assert "Grey Heron" in incident_cli("m.arden", "reference-data", "show", "REF-IS-01")
    proposed = incident_cli(
        "m.arden", "reference-data", "propose", "add", "intrusion_set", "Quiet Ferry"
    )
    assert "Proposed" in proposed
    pending = incident_cli("m.arden", "reference-data", "proposals")
    assert "Quiet Ferry" in pending
    proposal = json.loads(incident_cli("m.arden", "--json", "reference-data", "proposals"))[0]
    accepted = incident_cli("j.okafor", "reference-data", "accept", proposal["id"])
    assert "Accepted" in accepted


def test_reference_link_add_list_cite_delete(incident_cli: Cli) -> None:
    incident_cli("m.arden", "observations", "add", "INC-0001", "threat-actor", "Unknown")
    made = incident_cli(
        "m.arden",
        "reference-links",
        "add",
        "INC-0001",
        "TA-001",
        "attributed-to",
        "REF-IS-01",
        "--cite",
        "EV-001",
    )
    assert "RL-001" in made
    assert "Grey Heron" in incident_cli(
        "m.arden", "reference-links", "list", "INC-0001", "--source", "TA-001"
    )
    cited = incident_cli(
        "m.arden", "reference-links", "cite", "INC-0001", "RL-001", "EV-001", "--stance", "refutes"
    )
    assert "RL-001 now cites EV-001 (refutes)" in cited
    deleted = json.loads(
        incident_cli(
            "m.arden", "--json", "reference-links", "delete", "INC-0001", "RL-001", "--version", "1"
        )
    )
    assert deleted == {"deleted": "RL-001"}
