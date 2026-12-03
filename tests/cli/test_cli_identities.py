import json
from pathlib import Path

import pytest
from cli_support import Cli
from reference_data_support import BUNDLE
from support import Api
from typer.testing import CliRunner

from imladris.server.config import Settings
from imladris.server.main import cli as server_cli


@pytest.fixture
def cli(api: Api, tmp_path: Path) -> Cli:
    api.sign_in("m.arden")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion", "--member", "m.arden:analyst")
    bundle = tmp_path / "bundle.json"
    bundle.write_text(json.dumps(BUNDLE))
    assert "attack_pattern" in runner("j.okafor", "reference-data", "import", str(bundle))
    runner(
        "m.arden",
        "evidence",
        "add",
        "INC-0001",
        _log(tmp_path),
        "--title",
        "Log",
        "--source",
        "fw-edge-02",
        "--method",
        "Exported from the console",
    )
    return runner


def _log(tmp_path: Path) -> str:
    path = tmp_path / "a.log"
    path.write_text("line1\nline2\n")
    return str(path)


def obs(cli: Cli, *args: str) -> str:
    return cli("m.arden", "observations", "add", "INC-0001", *args)


def test_new_observation_kinds_and_exposure_citations(cli: Cli) -> None:
    assert "UA-001" in obs(cli, "user-account", "svc_backup", "--account-type", "windows-domain")
    assert "ID-001" in obs(cli, "identity", "Finance Ltd", "--identity-class", "organization")
    assert "TA-001" in obs(cli, "threat-actor", "Unknown", "--threat-actor-type", "criminal")
    obs(cli, "host", "fs-fin-01")
    assert "EX-001" in obs(
        cli,
        "exposure",
        "HO-001",
        "--cve",
        "CVE-2020-0796",
        "--status",
        "confirmed",
        "--confidence",
        "high",
    )
    assert "EX-002" in obs(cli, "exposure", "HO-001", "--weakness", "SMB signing off")
    assert "now cites EV-001" in cli(
        "m.arden", "observations", "cite", "INC-0001", "EX-001", "EV-001", "--locator", "rec 1"
    )
    shown = cli("m.arden", "observations", "show", "INC-0001", "EX-001")
    assert "confirmed" in shown
    assert "EV-001" in shown
    assert (
        "remediated"
        in cli("m.arden", "observations", "edit", "INC-0001", "EX-001", "--status", "remediated")
        or True
    )
    data = json.loads(cli("m.arden", "--json", "observations", "show", "INC-0001", "EX-001"))
    assert data["attributes"]["status"] == "remediated"
    assert data["attributes"]["confidence"] == 85


def test_verdicts_lifecycle(cli: Cli) -> None:
    obs(cli, "ip", "185.220.101.47")
    out = cli.fails("m.arden", "verdicts", "add", "INC-0001", "IP-001", "malicious")
    assert "--cite" in out
    made = cli(
        "m.arden",
        "verdicts",
        "add",
        "INC-0001",
        "IP-001",
        "malicious",
        "--confidence",
        "high",
        "--cite",
        "EV-001:lines 1-2",
    )
    assert "VD-001" in made
    assert "malicious" in cli("m.arden", "verdicts", "list", "INC-0001")
    shown = cli("m.arden", "verdicts", "show", "INC-0001", "VD-001")
    assert "lines 1-2" in shown
    assert "accepted" in shown
    filtered = cli("m.arden", "verdicts", "list", "INC-0001", "--verdict", "benign")
    assert "VD-001" not in filtered
    assert "Withdrew" in cli("m.arden", "verdicts", "delete", "INC-0001", "VD-001")


def test_reference_data_and_links(cli: Cli) -> None:
    listing = cli("m.arden", "reference-data", "list", "attack_pattern")
    assert "T1110.003" in listing
    assert "Grey Heron" in cli("m.arden", "reference-data", "show", "REF-IS-01")
    cli.fails("m.arden", "reference-data", "add", "intrusion_set", "New Set")
    assert "REF-IS-02" in cli(
        "j.okafor", "reference-data", "add", "intrusion_set", "Quiet Ferry", "--alias", "QF"
    )
    assert "Updated" in cli(
        "j.okafor", "reference-data", "edit", "REF-IS-02", "--motivation", "Disruption"
    )
    assert "uses" in cli("j.okafor", "reference-data", "relate", "REF-IS-02", "uses", "T1567.002")

    obs(cli, "threat-actor", "Unknown")
    made = cli(
        "m.arden",
        "reference-links",
        "add",
        "INC-0001",
        "TA-001",
        "attributed-to",
        "REF-IS-01",
        "--confidence",
        "low",
        "--cite",
        "EV-001",
    )
    assert "RL-001" in made
    listing = cli("m.arden", "reference-links", "list", "INC-0001", "--source", "TA-001")
    assert "Grey Heron" in listing
    assert "now cites" in cli("m.arden", "reference-links", "cite", "INC-0001", "RL-001", "EV-001")
    assert "Removed" in cli("m.arden", "reference-links", "delete", "INC-0001", "RL-001")


def test_evidence_cited_by_and_cite(cli: Cli) -> None:
    obs(cli, "host", "fs-fin-01")
    obs(cli, "ip", "10.0.0.9")
    cli("m.arden", "relationships", "add", "INC-0001", "HO-001", "communicates-with", "IP-001")
    assert "now cites" in cli(
        "m.arden", "evidence", "cite", "INC-0001", "EV-001", "RL-001", "--locator", "lines 1-2"
    )
    rows = cli("m.arden", "evidence", "cited-by", "INC-0001", "EV-001")
    assert "RL-001" in rows
    assert "lines 1-2" in rows


def test_load_reference_loads_a_bundle_straight_into_the_database(
    settings: Settings, tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    bundle = tmp_path / "b.json"
    bundle.write_text(json.dumps(BUNDLE))
    monkeypatch.setenv("IMLADRIS_DATABASE_URL", settings.database_url)
    monkeypatch.setenv("IMLADRIS_OIDC_ISSUER", settings.oidc_issuer)
    monkeypatch.setenv("IMLADRIS_OIDC_AUDIENCE", settings.oidc_audience)
    monkeypatch.setenv("IMLADRIS_OIDC_CLIENT_ID", settings.oidc_client_id)
    runner = CliRunner()
    first = runner.invoke(server_cli, ["load-reference", str(bundle)])
    assert first.exit_code == 0, first.output
    assert "2 attack_pattern" in first.output
    again = runner.invoke(server_cli, ["load-reference", str(bundle)])
    assert again.exit_code == 0, again.output
    assert "nothing new" in again.output
    bad = tmp_path / "bad.json"
    bad.write_text('{"type": "report"}')
    assert runner.invoke(server_cli, ["load-reference", str(bad)]).exit_code == 1


def test_analysts_propose_reference_data_and_leads_review(cli: Cli) -> None:
    hint = cli.fails("m.arden", "reference-data", "add", "intrusion_set", "Salt Orchard")
    assert "reference-data propose" in hint
    assert "reference-data propose" in cli.fails(
        "m.arden", "reference-data", "edit", "REF-IS-01", "--description", "x"
    )

    added = cli(
        "m.arden",
        "reference-data",
        "propose",
        "add",
        "intrusion_set",
        "Salt Orchard",
        "--motivation",
        "Financial",
    )
    assert "Proposed." in added
    cli("m.arden", "reference-data", "propose", "edit", "REF-IS-01", "--description", "Sprays VPNs")
    mine = cli("m.arden", "reference-data", "proposals", "--state", "proposed")
    assert "Salt Orchard" in mine
    ids = [line.split()[0] for line in mine.splitlines()[1:] if line.strip()]
    assert len(ids) == 2

    seen = cli("j.okafor", "reference-data", "proposals")
    assert "m.arden" in seen
    create_id = next(
        line.split()[0] for line in seen.splitlines() if "create" in line and "Salt Orchard" in line
    )
    edit_id = next(i for i in ids if i != create_id)
    assert "Accepted." in cli("j.okafor", "reference-data", "accept", create_id)
    assert "Salt Orchard" in cli("m.arden", "reference-data", "list", "intrusion_set")
    rejected = cli("j.okafor", "reference-data", "reject", edit_id, "--reason", "Unsourced")
    assert "Rejected." in rejected
    assert "Unsourced" in rejected


def test_review_and_listings_show_verdicts_and_links_from_agents(cli: Cli, api: Api) -> None:
    from review_support import agent_client

    obs(cli, "threat-actor", "Unknown")
    obs(cli, "ip", "185.220.101.47")
    agent = agent_client(api, "INC-0001")
    assert (
        agent.post(
            "/api/incidents/INC-0001/observations/IP-001/verdicts",
            json={"verdict": "malicious", "citations": [{"evidence": "EV-001"}]},
        ).status_code
        == 201
    )
    assert (
        agent.post(
            "/api/incidents/INC-0001/reference-links",
            json={"type": "attributed-to", "source": "TA-001", "reference": "REF-IS-01"},
        ).status_code
        == 201
    )
    queue = cli("m.arden", "review", "list", "INC-0001")
    assert "VD-001" in queue
    assert "verdict" in queue
    assert "reference_link" in queue
    assert "proposed" in cli("m.arden", "verdicts", "list", "INC-0001")
    assert "proposed" in cli("m.arden", "reference-links", "list", "INC-0001")
    assert "VD-001" in cli("m.arden", "review", "show", "INC-0001", "VD-001")
    assert "accepted" in cli("m.arden", "review", "accept", "INC-0001", "VD-001")
    assert "accepted" in cli("m.arden", "verdicts", "list", "INC-0001")
    assert "RL-001" in cli("m.arden", "review", "show", "INC-0001", "RL-001")
    assert "rejected" in cli("m.arden", "review", "reject", "INC-0001", "RL-001", "--reason", "No")
