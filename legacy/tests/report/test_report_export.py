import hashlib
import io

from pypdf import PdfReader
from report_support import export, scenario
from support import Api


def test_markdown_footnotes_every_statement_to_its_evidence_hash(api: Api, incident: str) -> None:
    scenario(api, incident)

    response = export(api, incident, "markdown", user="r.lindqvist")

    text = response.text
    assert response.headers["content-type"].startswith("text/markdown")
    assert response.headers["content-disposition"] == f'attachment; filename="{incident}-report.md"'
    assert "# Incident Report: Finance file-server intrusion" in text
    assert "**FD-001** Initial access was via the VPN account svc_backup[^1][^2]" in text
    assert "FD-002" not in text.split("## Findings")[1].split("## Timeline")[0]
    ev1 = hashlib.sha256(b"vpn log\n").hexdigest()
    assert f"[^1]: EV-001 VPN log, line 2 (supports FD-001, EVT-002) sha256 {ev1}" in text
    assert "refutes FD-001: password rotated" in text
    assert "| 2026-11-28 03:05 | EVT-003 | 4.2 GB outbound |" in text
    assert "no Evidence" in text


def test_pdf_carries_the_same_footnotes_and_non_latin_text(api: Api, incident: str) -> None:
    scenario(api, incident, statement="Café Zażółć sign-in as svc_backup")

    response = export(api, incident, "pdf")

    assert response.content.startswith(b"%PDF")
    text = "".join(p.extract_text() for p in PdfReader(io.BytesIO(response.content)).pages)
    flat = "".join(text.split())
    assert "Incident Report: Finance file-server intrusion" in text
    assert "FD-001" in text
    assert "EVT-003" in text
    assert "EV-001VPNlog,line2" in flat
    assert hashlib.sha256(b"vpn log\n").hexdigest() in flat
    assert "Café Zażółć sign-in as svc_backup" in text
    assert "Page1of" in flat


def test_export_is_recorded_with_the_file_hash(api: Api, incident: str) -> None:
    scenario(api, incident)

    response = export(api, incident, "markdown")

    assert response.headers["x-export-sha256"] == hashlib.sha256(response.content).hexdigest()
    audit = api.as_("j.okafor").get(f"/api/incidents/{incident}/audit").json()
    entry = next(a for a in audit if a["entity_type"] == "report_export")
    assert entry["after"]["sha256"] == response.headers["x-export-sha256"]
    assert entry["after"]["format"] == "markdown"
