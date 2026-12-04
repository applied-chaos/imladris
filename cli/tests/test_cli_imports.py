import json
from pathlib import Path

import pytest
from cli_support import Cli
from support import Api
from typer.testing import CliRunner

from imladris.cli.main import app

NMAP = """<?xml version="1.0"?>
<nmaprun scanner="nmap" args="nmap -sV 10.20.4.0/24" start="1764300000">
  <host starttime="1764300001" endtime="1764300060">
    <status state="up"/>
    <address addr="10.20.4.11" addrtype="ipv4"/>
    <address addr="00:11:22:33:44:55" addrtype="mac"/>
    <hostnames><hostname name="fs-fin-01" type="PTR"/></hostnames>
    <ports>
      <port protocol="tcp" portid="445"><state state="open"/>
        <service name="microsoft-ds" product="Windows SMB" version="3.1"/></port>
      <port protocol="tcp" portid="23"><state state="closed"/><service name="telnet"/></port>
      <port protocol="udp" portid="161"><state state="open"/><service name="snmp"/></port>
    </ports>
    <os><osmatch name="Windows Server 2019" accuracy="96"/></os>
  </host>
  <host><status state="down"/><address addr="10.20.4.99" addrtype="ipv4"/></host>
  <host>
    <status state="up"/><address addr="10.20.4.12" addrtype="ipv4"/>
    <ports>
      <port protocol="tcp" portid="22"><state state="open"/><service name="ssh"/></port>
    </ports>
  </host>
</nmaprun>
"""


@pytest.fixture
def cli(api: Api) -> Cli:
    api.sign_in("m.arden")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion", "--member", "m.arden:analyst")
    return runner


def parse(tmp_path: Path, xml: str = NMAP, *flags: str) -> Path:
    scan = tmp_path / "scan.xml"
    scan.write_text(xml)
    out = tmp_path / "bundle.json"
    result = CliRunner().invoke(app, ["parse", "nmap", str(scan), "-o", str(out), *flags])
    assert result.exit_code == 0, result.output
    return out


def test_nmap_xml_becomes_a_bundle_of_hosts_addresses_and_services(tmp_path: Path) -> None:
    bundle = json.loads(parse(tmp_path).read_text())

    assert (bundle["bundle_version"], bundle["source"]) == ("1.0", "nmap scan")
    data = [r["data"] for r in bundle["records"] if r["type"] == "observation"]
    assert [d["name"] for d in data if d["kind"] == "host"] == ["fs-fin-01", "10.20.4.12"]
    assert [d["address"] for d in data if d["kind"] == "ip_address"] == ["10.20.4.11", "10.20.4.12"]
    services = [d for d in data if d["kind"] == "service"]
    assert {(s["protocol"], s["port"]) for s in services} == {
        ("tcp", 445),
        ("udp", 161),
        ("tcp", 22),
    }
    smb = next(s for s in services if s["port"] == 445)
    assert (smb["product"], smb["version"], smb["host"]) == ("Windows SMB", "3.1", "host-1")
    fs = next(d for d in data if d["kind"] == "host")
    assert fs["os"] == "Windows Server 2019"
    assert fs["first_seen"] == "2025-11-28T03:20:01Z"
    assert {r["relationship_type"] for r in bundle["records"] if r["type"] == "relationship"} == {
        "assigned-to"
    }
    assert 23 not in {s["port"] for s in services}


def test_nmap_parser_refuses_other_xml_and_hostile_entities(tmp_path: Path) -> None:
    scan = tmp_path / "x.xml"
    runner = CliRunner()
    for text in (
        "<html/>",
        "not xml",
        '<?xml version="1.0"?><!DOCTYPE l [<!ENTITY a "aaaa">]><nmaprun>&a;</nmaprun>',
    ):
        scan.write_text(text)
        result = runner.invoke(app, ["parse", "nmap", str(scan)])
        assert result.exit_code == 1, text


def test_parsed_bundle_pushes_to_an_incident_and_is_idempotent(cli: Cli, tmp_path: Path) -> None:
    bundle = parse(tmp_path)

    first = cli("m.arden", "imports", "push", "INC-0001", str(bundle))
    again = cli("m.arden", "imports", "push", "INC-0001", str(bundle))

    assert "Imported." in first
    assert "IM-001  nmap scan  bundle v1.0" in first
    assert "Already imported; nothing changed." in again
    listed = cli("m.arden", "imports", "list", "INC-0001")
    assert "IM-001" in listed
    assert "nmap scan" in listed
    shown = cli("m.arden", "imports", "show", "INC-0001", "IM-001")
    assert "m.arden" in shown
    records = cli("m.arden", "imports", "records", "INC-0001", "IM-001", "--type", "observation")
    assert "10.20.4.11" in records
    assert "Showing 7 of 7" in records


def test_ndjson_push_and_rollback_with_preview(cli: Cli, tmp_path: Path) -> None:
    bundle = json.loads(parse(tmp_path).read_text())
    nd = tmp_path / "bundle.ndjson"
    header = {k: v for k, v in bundle.items() if k != "records"}
    nd.write_text("\n".join(json.dumps(x) for x in [header, *bundle["records"]]))
    cli("m.arden", "imports", "push", "INC-0001", str(nd))

    preview = cli("m.arden", "imports", "rollback", "INC-0001", "IM-001")
    assert "would tombstone 9 records" in preview
    assert "--confirm IM-001" in preview
    wrong = cli.fails("m.arden", "imports", "rollback", "INC-0001", "IM-001", "--confirm", "IM-2")
    assert "Type IM-001 to confirm" in wrong
    done = cli("m.arden", "imports", "rollback", "INC-0001", "IM-001", "--confirm", "IM-001")
    assert "ROLLED BACK by m.arden" in done
    restored = cli("m.arden", "imports", "restore", "INC-0001", "IM-001", "HO-001")
    assert "Restored HO-001" in restored


def test_bad_bundle_prints_every_problem(cli: Cli, tmp_path: Path) -> None:
    bad = tmp_path / "bad.json"
    bad.write_text(
        json.dumps(
            {
                "bundle_version": "1.0",
                "source": "x",
                "records": [
                    {
                        "type": "observation",
                        "id": "a",
                        "data": {"kind": "ip_address", "address": "x"},
                    },
                    {
                        "type": "observation",
                        "id": "b",
                        "data": {"kind": "ip_address", "address": "y"},
                    },
                ],
            }
        )
    )

    out = cli.fails("m.arden", "imports", "push", "INC-0001", str(bad))

    assert "record a" in out
    assert "record b" in out


def test_schema_command_prints_the_published_schema(cli: Cli) -> None:
    schema = json.loads(cli("m.arden", "imports", "schema"))

    assert schema["title"] == "BundleIn"
