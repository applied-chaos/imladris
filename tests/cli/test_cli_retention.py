import json

import pytest
from cli_support import Cli
from retention_support import expire
from support import Api


@pytest.fixture
def cli(api: Api) -> Cli:
    api.sign_in("k.mensah")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion")
    return runner


def test_lead_closes_with_a_period_and_an_admin_previews_and_purges(
    cli: Cli, api: Api, database_url: str
) -> None:
    for phase in ("contained", "eradicated", "recovered"):
        cli("j.okafor", "incident-status", "set", "INC-0001", phase, "--note", "done")
    closed = cli(
        "j.okafor",
        "incident-status",
        "set",
        "INC-0001",
        "closed",
        "--note",
        "Done",
        "--retention-years",
        "3",
    )
    assert "closed" in closed
    assert "Retention Period 3 years" in cli("j.okafor", "incident-status", "show", "INC-0001")

    shown = cli("k.mensah", "retention", "show", admin=True)
    assert "INC-0001" in shown
    assert "3 years" in shown
    assert "not yet" in shown
    assert "not yet" in cli("k.mensah", "retention", "preview", "INC-0001", admin=True)

    assert "5 years" in cli("k.mensah", "retention", "default", "5", admin=True)
    expire(database_url, "INC-0001")
    assert "eligible" in cli("k.mensah", "retention", "preview", "INC-0001", admin=True)
    cli.fails("k.mensah", "retention", "purge", "INC-0001", "--confirm", "INC-0009", admin=True)

    done = cli("k.mensah", "retention", "purge", "INC-0001", "--confirm", "INC-0001", admin=True)
    assert "purged" in done
    assert "k.mensah" in done
    assert (
        json.loads(cli("k.mensah", "--json", "retention", "show", admin=True))["closed"][0]["purge"]
        == "purged"
    )
