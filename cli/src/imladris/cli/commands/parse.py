import json
from datetime import UTC, datetime
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.commands.evidence import _upload, sha256_of
from imladris.cli.options import incident_path
from imladris.cli.output import State, state
from imladris.cli.parsers import csv_mapping
from imladris.cli.parsers import linux as linux_parser
from imladris.cli.parsers import nmap as nmap_parser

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
