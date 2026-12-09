import json
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="report",
    help="Incident reports as of a time, and immutable Published Reports",
    no_args_is_help=True,
)

INCIDENT = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")
AS_OF = typer.Option("--as-of", help="Report as of this instant (ISO 8601, not in the future)")
FORMAT = typer.Option("--format", help="markdown (default) or json")


def _show(data: dict[str, Any], fmt: str) -> str:
    if fmt == "json":
        return json.dumps(data, indent=2)
    if fmt != "markdown":
        fail("--format must be markdown or json")
    return str(data["markdown"])


@app.command()
def show(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    as_of: Annotated[str | None, AS_OF] = None,
    fmt: Annotated[str, FORMAT] = "markdown",
) -> None:
    """Print the report as of a time (default now), in Markdown or JSON."""
    st = state(ctx)
    view = st.api.get(f"/incidents/{incident}/report", params={"as_of": as_of} if as_of else {})
    if st.as_json:
        typer.echo(json.dumps(view, indent=2))
    else:
        typer.echo(_show(view, fmt))


@app.command()
def publish(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    as_of: Annotated[str | None, AS_OF] = None,
) -> None:
    """Publish the report (Reviewers only); it can never change afterwards."""
    st = state(ctx)
    status, published = st.api.post_with_status(
        f"/incidents/{incident}/reports", {"as_of": as_of} if as_of else {}
    )
    created = status == 201

    def render(p: dict[str, Any]) -> str:
        head = "Published" if created else "Already published (identical content)"
        return (
            f"{head} {p['reference']}\nas of {p['as_of']}\ndigest {p['digest']}\n"
            f"by {p['published_by']} at {utc(p['published_at'])}"
        )

    emit(st, published, render)


@app.command("list")
def list_(ctx: typer.Context, incident: Annotated[str, INCIDENT]) -> None:
    """List the Incident's Published Reports, newest first."""
    st = state(ctx)
    rows: list[dict[str, Any]] = []
    params: dict[str, str] = {}
    while True:
        page = st.api.get(f"/incidents/{incident}/reports", params=params)
        rows.extend(page["data"])
        if page["next_cursor"] is None:
            break
        params["cursor"] = page["next_cursor"]

    def render(items: list[dict[str, Any]]) -> str:
        if not items:
            return "No Published Reports."
        return table(
            [
                (
                    r["reference"],
                    r["as_of"],
                    r["conclusions"],
                    r["limitations"],
                    r["published_by"],
                    r["digest"][:12],
                )
                for r in items
            ],
            ["REF", "AS OF", "CONCLUSIONS", "LIMITATIONS", "BY", "DIGEST"],
        )

    emit(st, rows, render)


@app.command()
def get(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    report: Annotated[str, typer.Argument(metavar="REPORT", help="Published Report (RPT-1)")],
    fmt: Annotated[str, FORMAT] = "markdown",
) -> None:
    """Print a Published Report exactly as it was stored, with its digest."""
    st = state(ctx)
    published = st.api.get(f"/incidents/{incident}/reports/{report}")
    if st.as_json:
        typer.echo(json.dumps(published, indent=2))
    else:
        typer.echo(_show(published, fmt))
        if fmt == "markdown":
            typer.echo(f"\n{published['reference']} digest {published['digest']}")
