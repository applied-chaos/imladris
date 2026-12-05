import json
import time
from datetime import UTC, datetime
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.commands import evidence as evidence_command
from imladris.cli.commands.evidence import _upload, sha256_of
from imladris.cli.options import incident_path
from imladris.cli.output import State, state
from imladris.cli.parsers import csv_mapping
from imladris.cli.parsers import eml as eml_parser
from imladris.cli.parsers import evtx as evtx_parser
from imladris.cli.parsers import kev as kev_parser
from imladris.cli.parsers import linux as linux_parser
from imladris.cli.parsers import nmap as nmap_parser

EVIDENCE_POLL_SECONDS = 1.0

app = typer.Typer(
    name="parse",
    help="Turn raw tool output into an Import Bundle on this machine; nothing is sent",
    no_args_is_help=True,
)


def write_bundle(bundle: dict[str, Any], out: Path | None, ndjson: bool) -> str:
    if ndjson:
        header = {k: v for k, v in bundle.items() if k != "records"}
        text = "\n".join(json.dumps(x) for x in [header, *bundle["records"]]) + "\n"
    else:
        text = json.dumps(bundle, indent=2) + "\n"
    if out is not None:
        out.write_text(text)
    return text


@app.command()
def nmap(
    ctx: typer.Context,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, help="nmap -oX output")],
    out: Annotated[Path | None, typer.Option("--out", "-o", help="Write here, not stdout")] = None,
    ndjson: Annotated[bool, typer.Option(help="Write NDJSON instead of JSON")] = False,
    incident: Annotated[
        str | None,
        typer.Option(
            help="Reuse or upload the file as Evidence of this Incident and cite it from "
            "installed-on Relationships; with --evidence, check that Evidence instead"
        ),
    ] = None,
    evidence_code: Annotated[
        str | None,
        typer.Option("--evidence", help="Code of this file already uploaded as Evidence (EV-0001)"),
    ] = None,
) -> None:
    """Convert nmap XML to an Import Bundle (Hosts, IP Addresses, Services, Software).

    Service CPEs from -sV become Software the Service names, installed on its Host. Those
    Relationships cite the scan as Evidence: give --incident (uploads or reuses it) or
    --evidence EV-n. With neither they carry no citation and a warning is printed.
    """
    sha = sha256_of(file)[0]
    evidence = None
    if evidence_code is not None:
        if incident is not None:
            _check_evidence(state(ctx), incident, evidence_code, sha)
        evidence = nmap_parser.Evidence(evidence_code, sha)
    elif incident is not None:
        code = _evidence_for_file(
            state(ctx),
            incident,
            file,
            sha,
            {
                "title": file.name,
                "type": "command_output",
                "description": "nmap XML parsed by imladris parse nmap",
                "source_system": "nmap",
                "collection_method": "nmap -oX",
                "collected_at": datetime.now(UTC).isoformat(),
            },
            0,
        )
        evidence = nmap_parser.Evidence(code, sha)
    try:
        bundle = nmap_parser.convert(file.read_bytes(), evidence=evidence)
    except nmap_parser.NmapError as exc:
        fail(str(exc))
    if evidence is None and any(
        r["type"] == "relationship" and r["relationship_type"] == "installed-on"
        for r in bundle["records"]
    ):
        typer.echo(
            "warning: no --incident or --evidence; installed-on Relationships will cite no "
            "Evidence and cannot be Supported until the scan is uploaded and cited",
            err=True,
        )
    text = write_bundle(bundle, out, ndjson)
    if out is None:
        typer.echo(text, nl=False)
    else:
        typer.echo(f"Wrote {len(bundle['records'])} records to {out}", err=True)


@app.command()
def kev(
    file: Annotated[
        Path,
        typer.Argument(
            exists=True, dir_okay=False, help="known_exploited_vulnerabilities.json from CISA"
        ),
    ],
    out: Annotated[Path | None, typer.Option("--out", "-o", help="Write here, not stdout")] = None,
) -> None:
    """Convert the CISA KEV catalogue to a STIX bundle for `reference-data import`."""
    try:
        bundle = kev_parser.convert(file.read_bytes())
    except kev_parser.KevError as exc:
        fail(str(exc))
    text = json.dumps(bundle, indent=2) + "\n"
    if out is None:
        typer.echo(text, nl=False)
    else:
        out.write_text(text)
        typer.echo(f"Wrote {len(bundle['objects'])} Vulnerabilities to {out}", err=True)


def _wait_registered(st: State, incident: str, item: dict[str, Any], timeout: int) -> str:
    """Poll until the Evidence can be cited; returns its code."""
    deadline = time.monotonic() + timeout
    while item.get("status", "registered") != "registered":
        if item["status"] == "failed" or time.monotonic() >= deadline:
            fail(f"{item['code']} is {item['status']} and cannot be cited yet")
        time.sleep(EVIDENCE_POLL_SECONDS)
        item = st.api.get(f"/incidents/{incident}/evidence/{item['code']}")
    return str(item["code"])


def _evidence_for_file(
    st: State, incident: str, file: Path, sha: str, fields: dict[str, Any], timeout: int
) -> str:
    """Reuse the Evidence already holding these bytes, else upload the file; returns its code."""
    for item in st.api.get(incident_path(incident, "evidence")):
        if item.get("sha256") == sha and item.get("status") != "failed":
            return _wait_registered(st, incident, item, timeout)
    return _wait_registered(st, incident, _upload(st, incident, file, fields), timeout)


def _check_evidence(st: State, incident: str, code: str, sha: str) -> None:
    """Refuse a code that is not a registered Evidence of this Incident holding these bytes."""
    for item in st.api.get(incident_path(incident, "evidence")):
        if item.get("code") != code:
            continue
        if item.get("status") != "registered":
            fail(f"{code} is {item.get('status')}, not registered; it cannot be cited yet")
        if item.get("sha256") != sha:
            fail(f"{code} holds different bytes than this file (sha256 differs)")
        return
    fail(f"{incident} has no Evidence {code}")


@app.command()
def linux(
    ctx: typer.Context,
    file: Annotated[
        Path, typer.Argument(exists=True, dir_okay=False, help="auth.log, secure, journald JSON")
    ],
    out: Annotated[Path | None, typer.Option("--out", "-o", help="Write here, not stdout")] = None,
    ndjson: Annotated[bool, typer.Option(help="Write NDJSON instead of JSON")] = False,
    year: Annotated[
        int | None, typer.Option(help="Year of RFC 3164 lines (required for them)")
    ] = None,
    tz: Annotated[
        str | None, typer.Option(help="IANA zone of RFC 3164 lines, e.g. Europe/London")
    ] = None,
    incident: Annotated[
        str | None,
        typer.Option(
            help="Reuse or upload the file as Evidence of this Incident and cite it by line; "
            "with --evidence, check that Evidence instead"
        ),
    ] = None,
    evidence_code: Annotated[
        str | None,
        typer.Option("--evidence", help="Code of this file already uploaded as Evidence (EV-0001)"),
    ] = None,
) -> None:
    """Convert Linux logs (sshd logins, sudo, useradd) to an Import Bundle.

    Events cite the log as Evidence by line: give --incident (uploads or reuses it) or
    --evidence EV-n. With neither, Events carry no citation and a warning is printed.
    """
    data = file.read_bytes()
    evidence = None
    sha = sha256_of(file)[0]
    if evidence_code is not None:
        if incident is not None:
            _check_evidence(state(ctx), incident, evidence_code, sha)
        evidence = linux_parser.Evidence(evidence_code, sha)
    elif incident is not None:
        code = _evidence_for_file(
            state(ctx),
            incident,
            file,
            sha,
            {
                "title": file.name,
                "type": "log_extract",
                "description": "Linux log parsed by imladris parse linux",
                "source_system": "Linux host",
                "collection_method": "File copy",
                "collected_at": datetime.now(UTC).isoformat(),
            },
            0,
        )
        evidence = linux_parser.Evidence(code, sha)
    else:
        typer.echo(
            "warning: no --incident or --evidence; the Events will cite no Evidence and "
            "cannot be Supported until the log is uploaded and cited",
            err=True,
        )
    try:
        bundle = linux_parser.convert(data, name=file.name, year=year, tz=tz, evidence=evidence)
    except linux_parser.LinuxError as exc:
        fail(str(exc))
    text = write_bundle(bundle, out, ndjson)
    if out is None:
        typer.echo(text, nl=False)
    else:
        typer.echo(f"Wrote {len(bundle['records'])} records to {out}", err=True)


@app.command()
def csv(
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, help="CSV file")],
    mapping: Annotated[
        Path, typer.Option("--mapping", "-m", exists=True, dir_okay=False, help="YAML mapping file")
    ],
    out: Annotated[Path | None, typer.Option("--out", "-o", help="Write here, not stdout")] = None,
    ndjson: Annotated[bool, typer.Option(help="Write NDJSON instead of JSON")] = False,
) -> None:
    """Convert a CSV to an Import Bundle (Events or Observations) using a mapping file."""
    try:
        bundle = csv_mapping.convert(
            file.read_bytes(), csv_mapping.load_mapping(mapping.read_bytes())
        )
    except csv_mapping.CsvError as exc:
        fail("\n".join(exc.problems))
    text = write_bundle(bundle, out, ndjson)
    if out is None:
        typer.echo(text, nl=False)
    else:
        typer.echo(f"Wrote {len(bundle['records'])} records to {out}", err=True)


def _upload_evidence(st: State, incident: str, file: Path, timeout: int) -> str:
    """Reuse or upload the log as Evidence and wait until it can be cited; returns its code."""
    fields = evidence_command._meta(
        file.name,
        evidence_command.EvidenceType.FILE,
        "Windows event log as collected",
        "Windows event log",
        "evtx file as supplied",
        None,
        None,
        None,
    )
    return _evidence_for_file(st, incident, file, sha256_of(file)[0], fields, timeout)


@app.command()
def evtx(
    ctx: typer.Context,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, help="A .evtx log")],
    evidence: Annotated[
        str | None, typer.Option(help="Code of this file already uploaded as Evidence")
    ] = None,
    incident: Annotated[
        str | None,
        typer.Option(
            help="Reuse or upload the file as Evidence of this Incident first; "
            "with --evidence, check that Evidence instead"
        ),
    ] = None,
    event_id: Annotated[
        list[int] | None,
        typer.Option("--event-id", help="Also read this Event ID (repeat for more)"),
    ] = None,
    out: Annotated[Path | None, typer.Option("--out", "-o", help="Write here, not stdout")] = None,
    ndjson: Annotated[bool, typer.Option(help="Write NDJSON instead of JSON")] = False,
    timeout: Annotated[int, typer.Option(help="Seconds to wait for a large upload")] = 600,
) -> None:
    """Convert a Windows EVTX or Sysmon log to an Import Bundle of Events and what they name.

    Reads Event IDs 4624, 4625, 4672, 4688, 4720, 4732, 7045 and 1102, and Sysmon 1, 3, 11, 13
    and 22. Each Event cites the log as Evidence with the EventRecordID as locator, so the
    file must be Evidence first: give --incident to reuse or upload it, --evidence EV-n for a
    code you know (checked against the Incident when --incident is also given), or both.
    """
    if evidence is None and incident is None:
        fail("Give --evidence EV-0001, --incident INC-0001 or both")
    if incident is not None:
        if evidence is None:
            evidence = _upload_evidence(state(ctx), incident, file, timeout)
        else:
            _check_evidence(state(ctx), incident, evidence, sha256_of(file)[0])
    if evidence is None:
        return
    if incident is None:
        typer.echo(f"warning: {evidence} was not checked; add --incident to validate it", err=True)
    try:
        parsed = evtx_parser.parse(file.read_bytes(), evidence, event_id or ())
    except evtx_parser.EvtxError as exc:
        fail(str(exc))
    bundle = parsed.bundle
    for warning in parsed.warnings:
        typer.echo(f"warning: {warning}", err=True)
    text = write_bundle(bundle, out, ndjson)
    if out is None:
        typer.echo(text, nl=False)
    else:
        events = sum(1 for r in bundle["records"] if r["type"] == "event")
        typer.echo(
            f"Wrote {events} events ({len(bundle['records'])} records) from "
            f"{parsed.scanned} log records to {out}",
            err=True,
        )


@app.command()
def eml(
    ctx: typer.Context,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, help="A .eml message")],
    evidence: Annotated[
        str | None, typer.Option(help="Code of this file already uploaded as Evidence")
    ] = None,
    incident: Annotated[
        str | None,
        typer.Option(
            help="Reuse or upload the file as Evidence of this Incident first; "
            "with --evidence, check that Evidence instead"
        ),
    ] = None,
    out: Annotated[Path | None, typer.Option("--out", "-o", help="Write here, not stdout")] = None,
    ndjson: Annotated[bool, typer.Option(help="Write NDJSON instead of JSON")] = False,
    timeout: Annotated[int, typer.Option(help="Seconds to wait for a large upload")] = 600,
) -> None:
    """Convert an .eml message to an Import Bundle: Email Addresses, the message, attachment
    Files and the URLs in its bodies.

    Every record cites the message as Evidence with a locator such as header:From or
    attachment:invoice.pdf, so the file must be Evidence first: give --incident to reuse or
    upload it, --evidence EV-n for a code you know (checked when --incident is also given).
    """
    if evidence is None and incident is None:
        fail("Give --evidence EV-0001, --incident INC-0001 or both")
    sha = sha256_of(file)[0]
    if incident is not None:
        if evidence is None:
            fields = evidence_command._meta(
                file.name,
                evidence_command.EvidenceType.FILE,
                "Email message as collected",
                "Email message",
                "eml file as supplied",
                None,
                None,
                None,
            )
            evidence = _evidence_for_file(state(ctx), incident, file, sha, fields, timeout)
        else:
            _check_evidence(state(ctx), incident, evidence, sha)
    if evidence is None:
        return
    if incident is None:
        typer.echo(f"warning: {evidence} was not checked; add --incident to validate it", err=True)
    try:
        parsed = eml_parser.parse(
            file.read_bytes(), eml_parser.Evidence(evidence, sha), name=file.name
        )
    except eml_parser.EmlError as exc:
        fail(str(exc))
    for warning in parsed.warnings:
        typer.echo(f"warning: {warning}", err=True)
    text = write_bundle(parsed.bundle, out, ndjson)
    if out is None:
        typer.echo(text, nl=False)
    else:
        typer.echo(f"Wrote {len(parsed.bundle['records'])} records to {out}", err=True)
