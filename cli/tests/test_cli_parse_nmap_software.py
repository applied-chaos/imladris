import hashlib
import json
from pathlib import Path
from typing import Any

from jsonschema import Draft202012Validator
from typer.testing import CliRunner

from imladris.cli.main import app
from imladris.cli.parsers import nmap

SCHEMA = json.loads(
    (Path(__file__).parents[2] / "resources/schemas/import-bundle.schema.json").read_text()
)

SCAN = b"""<?xml version="1.0"?>
<nmaprun scanner="nmap" args="nmap -sV 10.20.4.0/24">
  <host><status state="up"/><address addr="10.20.4.11" addrtype="ipv4"/>
    <ports>
      <port protocol="tcp" portid="22"><state state="open"/>
        <service name="ssh" product="OpenSSH" version="9.2p1">
          <cpe>cpe:/a:openbsd:openssh:9.2p1</cpe><cpe>cpe:/o:linux:linux_kernel</cpe></service></port>
      <port protocol="tcp" portid="8080"><state state="open"/>
        <service name="http" product="Custom" version="1"/></port>
    </ports></host>
  <host><status state="up"/><address addr="10.20.4.12" addrtype="ipv4"/>
    <ports>
      <port protocol="tcp" portid="22"><state state="open"/>
        <service name="ssh" product="OpenSSH" version="9.2p1">
          <cpe>cpe:/a:openbsd:openssh:9.2p1</cpe></service></port>
    </ports></host>
</nmaprun>
"""
SHA = hashlib.sha256(SCAN).hexdigest()


def records(bundle: dict[str, Any], type_: str) -> list[dict[str, Any]]:
    return [r for r in bundle["records"] if r["type"] == type_]


def test_cpe_uri_becomes_cpe_2_3_and_non_applications_are_skipped() -> None:
    parsed = nmap.cpe_to_2_3("cpe:/a:openbsd:openssh:9.2p1")
    assert parsed is not None
    assert parsed["cpe"] == "cpe:2.3:a:openbsd:openssh:9.2p1:*:*:*:*:*:*:*"
    assert nmap.cpe_to_2_3("cpe:/o:linux:linux_kernel") is None
    escaped = nmap.cpe_to_2_3("cpe:/a:v:p%3a:1")
    assert escaped is not None
    assert escaped["cpe"] == "cpe:2.3:a:v:p\\::1:*:*:*:*:*:*:*"


def test_service_cpe_yields_one_software_installed_on_each_host() -> None:
    bundle = nmap.convert(SCAN, evidence=nmap.Evidence("EV-001", SHA))
    assert list(Draft202012Validator(SCHEMA).iter_errors(bundle)) == []

    software = [r for r in records(bundle, "observation") if r["data"]["kind"] == "software"]
    assert [s["data"] for s in software] == [
        {
            "kind": "software",
            "name": "OpenSSH",
            "vendor": "openbsd",
            "cpe": "cpe:2.3:a:openbsd:openssh:9.2p1:*:*:*:*:*:*:*",
            "product_version": "9.2p1",
        }
    ]
    sw_id = software[0]["id"]
    services = {
        (r["data"]["host"], r["data"]["port"]): r["data"]
        for r in records(bundle, "observation")
        if r["data"]["kind"] == "service"
    }
    assert services[("host-1", 22)]["software"] == sw_id
    assert services[("host-2", 22)]["software"] == sw_id
    assert "software" not in services[("host-1", 8080)]
    assert (
        services[("host-1", 8080)]["product"],
        services[("host-1", 8080)]["product_version"],
    ) == (
        "Custom",
        "1",
    )

    installed = records(bundle, "relationship")
    installed = [r for r in installed if r["relationship_type"] == "installed-on"]
    assert [(r["source"], r["target"]) for r in installed] == [(sw_id, "host-1"), (sw_id, "host-2")]
    assert all(r["citations"][0]["evidence"] == "EV-001" for r in installed)
    assert all(r["citations"][0]["sha256"] == SHA for r in installed)


def test_rerun_gives_the_same_bundle_ids() -> None:
    assert nmap.convert(SCAN) == nmap.convert(SCAN)


def test_without_evidence_the_relationship_has_no_citation_and_cli_warns(tmp_path: Path) -> None:
    scan = tmp_path / "scan.xml"
    scan.write_bytes(SCAN)
    out = tmp_path / "bundle.json"
    result = CliRunner().invoke(app, ["parse", "nmap", str(scan), "-o", str(out)])
    assert result.exit_code == 0, result.output
    assert "no --incident or --evidence" in result.output
    bundle = json.loads(out.read_text())
    assert list(Draft202012Validator(SCHEMA).iter_errors(bundle)) == []
    assert all(
        "citations" not in r
        for r in records(bundle, "relationship")
        if r["relationship_type"] == "installed-on"
    )


def test_evidence_code_is_cited_offline(tmp_path: Path) -> None:
    scan = tmp_path / "scan.xml"
    scan.write_bytes(SCAN)
    out = tmp_path / "bundle.json"
    result = CliRunner().invoke(
        app, ["parse", "nmap", str(scan), "-o", str(out), "--evidence", "EV-0003"]
    )
    assert result.exit_code == 0, result.output
    bundle = json.loads(out.read_text())
    cite = next(
        r for r in records(bundle, "relationship") if r["relationship_type"] == "installed-on"
    )["citations"][0]
    assert (cite["evidence"], cite["sha256"]) == ("EV-0003", SHA)
