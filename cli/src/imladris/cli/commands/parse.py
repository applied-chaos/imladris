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
from imladris.cli.parsers import evtx as evtx_parser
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
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, help="nmap -oX output")],
    out: Annotated[Path | None, typer.Option("--out", "-o", help="Write here, not stdout")] = None,
    ndjson: Annotated[bool, typer.Option(help="Write NDJSON instead of JSON")] = False,
) -> None:
    """Convert nmap XML to an Import Bundle (Hosts, IP Addresses, Services)."""
    try:
        bundle = nmap_parser.convert(file.read_bytes())
    except nmap_parser.NmapError as exc:
        fail(str(exc))
    text = write_bundle(bundle, out, ndjson)
    if out is None:
        typer.echo(text, nl=False)
    else:
        typer.echo(f"Wrote {len(bundle['records'])} records to {out}", err=True)


def _linux_evidence(st: State, incident: str, file: Path, sha: str) -> linux_parser.Evidence:
    """Reuse the registered Evidence with these bytes, else upload the file."""
    for item in st.api.get(incident_path(incident, "evidence")):
        if item.get("sha256") == sha and item.get("status") == "registered":
            return linux_parser.Evidence(item["code"], sha)
    created = _upload(
        st,
        incident,
        file,
        {
            "title": file.name,
            "type": "log_extract",
            "description": "Linux log parsed by imladris parse linux",
            "source_system": "Linux host",
            "collection_method": "File copy",
            "collected_at": datetime.now(UTC).isoformat(),
        },
    )
    if created.get("status") != "registered":
        fail(
            f"{created['code']} is {created.get('status')}, not registered yet; "
            "run the command again once it is (the Evidence is reused by hash)"
        )
    return linux_parser.Evidence(created["code"], sha)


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
        typer.Option(help="Upload the file as Evidence to this Incident and cite it by line"),
    ] = None,
) -> None:
    """Convert Linux logs (sshd logins, sudo, useradd) to an Import Bundle."""
    data = file.read_bytes()
    evidence = None
    if incident is not None:
        evidence = _linux_evidence(state(ctx), incident, file, sha256_of(file)[0])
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
    """Upload the log as Evidence and wait until it can be cited; returns its code."""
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
    item = evidence_command._upload(st, incident, file, fields)
    deadline = time.monotonic() + timeout
    while item.get("status", "registered") != "registered":
        if item["status"] == "failed" or time.monotonic() >= deadline:
            fail(f"{item['code']} is {item['status']} and cannot be cited yet")
        time.sleep(EVIDENCE_POLL_SECONDS)
        item = st.api.get(f"/incidents/{incident}/evidence/{item['code']}")
    return str(item["code"])


@app.command()
def evtx(
    ctx: typer.Context,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, help="A .evtx log")],
    evidence: Annotated[
        str | None, typer.Option(help="Code of this file already uploaded as Evidence")
    ] = None,
    incident: Annotated[
        str | None, typer.Option(help="Upload the file as Evidence to this Incident first")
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
    file must be Evidence first: give its code with --evidence, or --incident to upload it now.
    """
    if (evidence is None) == (incident is None):
        fail("Give exactly one of --evidence EV-0001 or --incident INC-0001")
    if evidence is None and incident is not None:
        evidence = _upload_evidence(state(ctx), incident, file, timeout)
    if evidence is None:
        return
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
