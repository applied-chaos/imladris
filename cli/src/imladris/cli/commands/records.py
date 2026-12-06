from typing import Annotated, Any

import typer

from imladris.cli.options import (
    SavedOption,
    incident_path,
    resolve_filter,
)
from imladris.cli.output import emit, state, table

app = typer.Typer(
    name="records",
    help="Records of any type in one Incident",
    no_args_is_help=True,
)


def _render_list(items: list[dict[str, Any]]) -> str:
    rows = [
        (
            r["type"],
            r["code"],
            r["title"],
            r["review_state"] or "-",
            ", ".join(t["name"] for t in r["tags"]) or "-",
        )
        for r in items
    ]
    return table(rows, ["TYPE", "CODE", "TITLE", "REVIEW", "TAGS"])


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    filter_: Annotated[
        str | None,
        typer.Option("--filter", help="Filter text, as in the web search box"),
    ] = None,
    limit: Annotated[int | None, typer.Option(min=1, help="Page size")] = None,
    offset: Annotated[int | None, typer.Option(min=0, help="Rows to skip")] = None,
    saved: SavedOption = None,
) -> None:
    """List every record of an Incident, whatever its type."""
    st = state(ctx)
    filter_ = resolve_filter(st, code, "records", filter_, saved)
    raw = {"filter": filter_, "limit": limit, "offset": offset}
    params = {k: v for k, v in raw.items() if v is not None and v != ""}
    emit(st, st.api.get(incident_path(code, "records"), params=params), _render_list)
