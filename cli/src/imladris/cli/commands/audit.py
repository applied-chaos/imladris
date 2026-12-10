import json
from pathlib import Path
from typing import Annotated

import typer

from imladris.cli.output import state
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="audit",
    help="Audit history (Administrators)",
    no_args_is_help=True,
)


@app.command()
def export(
    ctx: typer.Context,
    incident: Annotated[
        str, typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")
    ],
    descendants: Annotated[
        bool,
        typer.Option(
            "--descendants/--no-descendants",
            help="Include sub-incidents (default) or only this Incident",
        ),
    ] = True,
    out: Annotated[
        Path | None,
        typer.Option("--out", help="Write the JSON here instead of printing it"),
    ] = None,
) -> None:
    """Export an Incident's audit history, with its sub-incidents', as JSON."""
    entries = all_rows(
        state(ctx).api,
        f"/incidents/{incident}/audit-export",
        params={} if descendants else {"descendants": "false"},
    )
    text = json.dumps(entries, indent=2)
    if out is None:
        typer.echo(text)
        return
    out.write_text(text + "\n")
    typer.echo(f"Wrote {len(entries)} entries to {out}")
