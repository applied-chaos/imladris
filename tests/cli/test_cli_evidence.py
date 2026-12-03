import hashlib
import json
from pathlib import Path

import click
import pytest
from cli_support import Cli
from support import Api

from imladris.cli.main import app

LOG = b"2026-11-28T02:13:07Z ACCEPT user=svc_backup src=185.220.101.47\n"
SHA = hashlib.sha256(LOG).hexdigest()


@pytest.fixture
def cli(api: Api) -> Cli:
    api.sign_in("m.arden")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion", "--member", "m.arden:analyst")
    return runner


@pytest.fixture
def logfile(tmp_path: Path) -> Path:
    path = tmp_path / "vpn-auth.log"
    path.write_bytes(LOG)
    return path


def add(cli: Cli, logfile: Path, *extra: str) -> str:
    return cli(
        "m.arden",
        "evidence",
        "add",
        "INC-0001",
        str(logfile),
        "--title",
        "VPN authentication log",
        "--type",
        "log_extract",
        "--source",
        "fw-edge-02",
        "--method",
        "Exported from the console",
        "--collected-at",
        "2026-11-29T01:12:00Z",
        *extra,
    )


def test_cli_adds_evidence_hashing_the_file_locally(cli: Cli, logfile: Path) -> None:
    out = add(cli, logfile)

    assert "EV-001" in out
    assert SHA in out
    entries = json.loads(cli("m.arden", "--json", "evidence", "custody", "INC-0001", "EV-001"))
    assert entries[0]["hash_verified"] is True


def test_cli_refuses_evidence_without_provenance(cli: Cli, logfile: Path) -> None:
    result = cli.runner.invoke(app, ["evidence", "add", "INC-0001", str(logfile), "--title", "x"])

    assert result.exit_code == 2
    assert "--source" in click.unstyle(result.output)


def test_cli_lists_and_shows_evidence(cli: Cli, logfile: Path) -> None:
    add(cli, logfile)

    listing = cli("m.arden", "evidence", "list", "INC-0001", "--type", "log_extract")
    shown = cli("m.arden", "evidence", "show", "INC-0001", "EV-001")

    assert "EV-001" in listing
    assert "VPN authentication log" in listing
    assert "fw-edge-02" in shown
    assert SHA in shown


def test_cli_downloads_the_exact_bytes(cli: Cli, logfile: Path, tmp_path: Path) -> None:
    add(cli, logfile)
    target = tmp_path / "out.log"

    cli("m.arden", "evidence", "download", "INC-0001", "EV-001", "--output", str(target))

    assert target.read_bytes() == LOG
    assert "accessed" in cli("m.arden", "evidence", "custody", "INC-0001", "EV-001")


def test_cli_registers_a_large_item_by_hash(cli: Cli) -> None:
    out = cli(
        "m.arden",
        "evidence",
        "register",
        "INC-0001",
        "--sha256",
        "ab" * 32,
        "--size",
        str(16 * 1024**3),
        "--location",
        "sealed drive 7",
        "--title",
        "Memory image",
        "--source",
        "fs-fin-01",
        "--method",
        "Disk or memory image",
        "--type",
        "file",
        "--collected-at",
        "2026-11-29T04:50:00Z",
    )

    assert "EV-001" in out
    assert "sealed drive 7" in cli("m.arden", "evidence", "show", "INC-0001", "EV-001")


def test_cli_records_a_transfer_and_verifies_a_hash(cli: Cli, logfile: Path) -> None:
    add(cli, logfile)

    cli(
        "m.arden",
        "evidence",
        "transfer",
        "INC-0001",
        "EV-001",
        "--detail",
        "Handed to Legal",
        "--file",
        str(logfile),
    )
    out = cli("m.arden", "evidence", "verify", "INC-0001", "EV-001")

    assert "matches" in out
    entries = json.loads(cli("m.arden", "--json", "evidence", "custody", "INC-0001", "EV-001"))
    assert [e["action"] for e in entries] == ["collected", "transferred", "verified"]
    assert entries[1]["hash_verified"] is True


def test_cli_supersedes_earlier_evidence(cli: Cli, logfile: Path) -> None:
    add(cli, logfile)
    add(cli, logfile, "--supersedes", "EV-001")

    assert "superseded by EV-002" in cli("m.arden", "evidence", "show", "INC-0001", "EV-001")


def test_cli_restricts_evidence_and_shows_a_hidden_view_to_members_who_are_not_named(
    cli: Cli, logfile: Path
) -> None:
    add(cli, logfile, "--restrict-to", "m.arden")

    hidden = cli("j.okafor", "evidence", "show", "INC-0001", "EV-001")
    assert "Restricted" in hidden
    assert SHA in hidden
    assert "VPN authentication log" not in hidden
    assert "VPN authentication log" not in cli("j.okafor", "evidence", "list", "INC-0001")

    cli(
        "j.okafor",
        "evidence",
        "restrict",
        "INC-0001",
        "EV-001",
        "--to",
        "m.arden",
        "--to",
        "j.okafor",
    )
    assert "VPN authentication log" in cli("j.okafor", "evidence", "show", "INC-0001", "EV-001")

    cli("j.okafor", "evidence", "unrestrict", "INC-0001", "EV-001")
    shown = json.loads(cli("j.okafor", "--json", "evidence", "show", "INC-0001", "EV-001"))
    assert shown["restricted"] is False


def test_cli_download_of_restricted_evidence_you_are_not_named_on_is_refused(
    cli: Cli, logfile: Path, tmp_path: Path
) -> None:
    add(cli, logfile, "--restrict-to", "m.arden")

    out = cli.fails("j.okafor", "evidence", "download", "INC-0001", "EV-001")

    assert "not named" in out or "named members" in out


def test_cli_creates_a_redaction_linked_to_the_original(
    cli: Cli, logfile: Path, tmp_path: Path
) -> None:
    add(cli, logfile, "--restrict-to", "m.arden")
    redacted = tmp_path / "redacted.log"
    redacted.write_bytes(b"ACCEPT user=[removed]\n")

    out = cli(
        "m.arden",
        "evidence",
        "redact",
        "INC-0001",
        "EV-001",
        str(redacted),
        "--title",
        "VPN log, redacted",
        "--source",
        "fw-edge-02",
        "--method",
        "Redacted by hand",
        "--type",
        "log_extract",
    )

    assert "EV-002" in out
    assert "Redacted from   EV-001" in out
    assert "Redacted copies EV-002" in cli("m.arden", "evidence", "show", "INC-0001", "EV-001")
