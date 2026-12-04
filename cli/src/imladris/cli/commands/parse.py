import json
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.parsers import csv_mapping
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
