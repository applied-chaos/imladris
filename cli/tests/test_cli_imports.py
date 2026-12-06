import json
from pathlib import Path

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


def parse(tmp_path: Path, xml: str = NMAP, *flags: str) -> Path:
    scan = tmp_path / "scan.xml"
    scan.write_text(xml)
    out = tmp_path / "bundle.json"
    result = CliRunner().invoke(app, ["parse", "nmap", str(scan), "-o", str(out), *flags])
    assert result.exit_code == 0, result.output
    return out


def test_nmap_xml_becomes_a_bundle_of_hosts_addresses_and_services(tmp_path: Path) -> None:
    bundle = json.loads(parse(tmp_path).read_text())

    assert (bundle["bundle_version"], bundle["source"]) == ("2.1", "nmap scan")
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
    assert (smb["product"], smb["product_version"], smb["host"]) == ("Windows SMB", "3.1", "host-1")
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
