import json

import pytest
from cli_support import Cli
from support import Api


@pytest.fixture
def cli(api: Api) -> Cli:
    api.sign_in("m.arden")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion", "--member", "m.arden:analyst")
    return runner


def add(cli: Cli, *args: str) -> str:
    return cli("m.arden", "observations", "add", "INC-0001", *args)


def test_add_each_kind_then_list_and_show(cli: Cli) -> None:
    assert "HO-001" in add(cli, "host", "fs-fin-01", "--os", "Windows Server 2019")
    assert "IP-001" in add(cli, "ip", "185.220.101.47")
    assert "DN-001" in add(cli, "domain", "Files.Example.com")
    assert "NW-001" in add(cli, "network", "10.20.4.0/24")
    assert "SV-001" in add(cli, "service", "445/tcp", "--host", "HO-001", "--product", "smb")
    assert "FI-001" in add(cli, "file", "rclone.exe", "--path", "C:\\tools\\rclone.exe")

    listing = cli("m.arden", "observations", "list", "INC-0001", "--kind", "ip_address")
    assert "IP-001" in listing
    assert "HO-001" not in listing
    assert "445/tcp" in cli("m.arden", "observations", "list", "INC-0001", "--q", "445")

    shown = cli("m.arden", "observations", "show", "INC-0001", "HO-001")
    assert "fs-fin-01" in shown
    assert "Windows Server 2019" in shown


def test_edit_and_duplicate(cli: Cli) -> None:
    add(cli, "host", "fs-fin-01")
    cli("m.arden", "observations", "edit", "INC-0001", "HO-001", "--os", "Windows Server 2022")
    assert "Windows Server 2022" in cli("m.arden", "observations", "show", "INC-0001", "HO-001")
    assert "HO-001" in cli.fails("m.arden", "observations", "add", "INC-0001", "host", "FS-FIN-01")


def test_relationships_add_cite_list_and_json(
    cli: Cli, tmp_path_factory: pytest.TempPathFactory
) -> None:
    add(cli, "host", "fs-fin-01")
    add(cli, "ip", "10.20.4.11")
    evidence = tmp_path_factory.mktemp("ev") / "a.log"
    evidence.write_bytes(b"x\n")
    cli(
        "m.arden",
        "evidence",
        "add",
        "INC-0001",
        str(evidence),
        "--title",
        "Log",
        "--source",
        "fw-edge-02",
        "--method",
        "Exported from the console",
        "--collected-at",
        "2026-11-29T01:12:00Z",
    )

    out = cli(
        "m.arden",
        "relationships",
        "add",
        "INC-0001",
        "IP-001",
        "assigned-to",
        "HO-001",
        "--from",
        "2026-11-01T00:00:00Z",
        "--confidence",
        "high",
        "--cite",
        "EV-001",
        "--locator",
        "line 1",
    )
    assert "RL-001" in out
    assert "assigned-to" in cli(
        "m.arden", "relationships", "list", "INC-0001", "--observation", "HO-001"
    )
    cli("m.arden", "relationships", "cite", "INC-0001", "RL-001", "EV-001", "--stance", "refutes")
    data = json.loads(cli("m.arden", "--json", "relationships", "show", "INC-0001", "RL-001"))
    assert data["confidence"] == 85
    assert [c["stance"] for c in data["citations"]] == ["supports", "refutes"]
    assert "resolves-to" in cli("m.arden", "relationships", "types", "INC-0001")


def test_invalid_relationship_is_refused_with_the_reason(cli: Cli) -> None:
    add(cli, "host", "fs-fin-01")
    add(cli, "ip", "10.20.4.11")
    out = cli.fails(
        "m.arden", "relationships", "add", "INC-0001", "HO-001", "resolves-to", "IP-001"
    )
    assert "related-to" in out


def test_delete_relationship(cli: Cli) -> None:
    add(cli, "host", "a")
    add(cli, "host", "b")
    cli("m.arden", "relationships", "add", "INC-0001", "HO-001", "related-to", "HO-002")
    cli("m.arden", "relationships", "delete", "INC-0001", "RL-001")
    assert "RL-001" not in cli("m.arden", "relationships", "list", "INC-0001")


def test_merge_preview_merge_list_and_unmerge(
    cli: Cli, tmp_path_factory: pytest.TempPathFactory
) -> None:
    add(cli, "ip", "10.20.4.11")
    add(cli, "ip", "10.20.4.12")
    evidence = tmp_path_factory.mktemp("ev") / "a.log"
    evidence.write_bytes(b"x\n")
    cli(
        "m.arden",
        "evidence",
        "add",
        "INC-0001",
        str(evidence),
        "--title",
        "Log",
        "--source",
        "fw-edge-02",
        "--method",
        "Exported from the console",
        "--collected-at",
        "2026-11-29T01:12:00Z",
    )
    preview = cli(
        "m.arden", "observations", "merge", "INC-0001", "IP-002", "--into", "IP-001", "--preview"
    )
    assert "address" in preview
    assert "conflict" in preview

    failed = cli.fails(
        "m.arden",
        "observations",
        "merge",
        "INC-0001",
        "IP-002",
        "--into",
        "IP-001",
        "--cite",
        "EV-001",
    )
    assert "address" in failed

    done = cli(
        "m.arden",
        "observations",
        "merge",
        "INC-0001",
        "IP-002",
        "--into",
        "IP-001",
        "--cite",
        "EV-001",
        "--keep",
        "address=survivor",
        "--locator",
        "record 1",
    )
    assert "IP-002" in done
    assert "IP-001" in done

    listing = cli("m.arden", "observations", "merges", "INC-0001", "IP-001")
    assert "IP-002" in listing
    merge_id = json.loads(cli("m.arden", "--json", "observations", "merges", "INC-0001", "IP-001"))[
        0
    ]["id"]
    assert "reversed" in cli("m.arden", "observations", "unmerge", "INC-0001", merge_id).lower()
    assert "IP-002" in cli("m.arden", "observations", "list", "INC-0001")
