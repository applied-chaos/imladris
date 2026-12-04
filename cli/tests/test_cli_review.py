import json

import pytest
from agents_support import as_agent
from cli_support import Cli
from evidence_support import upload
from support import Api


@pytest.fixture
def cli(api: Api) -> Cli:
    api.sign_in("m.arden")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion", "--member", "m.arden:analyst")
    return runner


def test_lead_issues_lists_and_revokes_a_token(cli: Cli) -> None:
    issued = json.loads(
        cli("j.okafor", "--json", "agents", "issue", "INC-0001", "agent:triage-bot", "--days", "30")
    )
    assert issued["token"].startswith("imt_")
    assert issued["scopes"] == ["read", "propose"]

    listed = cli("m.arden", "agents", "list", "INC-0001")
    assert "agent:triage-bot" in listed
    assert issued["token"] not in listed

    cli("j.okafor", "agents", "revoke", "INC-0001", issued["id"], "--version", "1")
    assert "agent:triage-bot" not in cli("m.arden", "agents", "list", "INC-0001")


def test_review_list_show_accept_and_reject(cli: Cli, api: Api) -> None:
    token = json.loads(
        cli("j.okafor", "--json", "agents", "issue", "INC-0001", "agent:triage-bot", "--days", "5")
    )["token"]
    ev = upload(api, "INC-0001")["code"]
    agent = as_agent(api, token)
    for statement, citations in (("Spray", [{"target": ev}]), ("Exfiltration", [])):
        assert (
            agent.post(
                "/api/incidents/INC-0001/findings",
                json={"statement": statement, "citations": citations},
            )
        ).status_code == 201

    listing = cli("m.arden", "review", "list", "INC-0001")
    assert "FD-001" in listing
    assert "agent:triage-bot" in listing
    assert "2 proposed" in listing
    assert "Spray" in cli("m.arden", "review", "show", "INC-0001", "FD-001")

    cli("m.arden", "review", "accept", "INC-0001", "FD-001", "--reason", "Checked logs")
    out = cli("m.arden", "review", "reject", "INC-0001", "FD-002", "--reason", "No evidence")
    assert "rejected" in out
    assert "0 proposed" in cli("m.arden", "review", "list", "INC-0001")
    failure = cli.fails("m.arden", "review", "reject", "INC-0001", "FD-001", "--reason", " ")
    assert "reason" in failure.lower()


def test_review_takes_an_agents_observation_and_shows_its_state(cli: Cli, api: Api) -> None:
    token = json.loads(
        cli("j.okafor", "--json", "agents", "issue", "INC-0001", "agent:triage-bot", "--days", "5")
    )["token"]
    response = as_agent(api, token).post(
        "/api/incidents/INC-0001/observations", json={"kind": "host", "name": "wks-fin-14"}
    )
    assert response.status_code == 201

    listing = cli("m.arden", "review", "list", "INC-0001", "--kind", "observation")
    assert "HO-001" in listing
    assert "n/a" in listing
    assert "proposed" in cli("m.arden", "observations", "show", "INC-0001", "HO-001")
    assert "proposed" in cli("m.arden", "observations", "list", "INC-0001")

    cli("m.arden", "review", "accept", "INC-0001", "HO-001")

    assert "accepted" in cli("m.arden", "observations", "show", "INC-0001", "HO-001")
