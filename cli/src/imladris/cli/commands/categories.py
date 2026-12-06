from typing import Annotated, Any

import typer

from imladris.cli.commands.tags import bulk_selection, render_bulk
from imladris.cli.options import incident_path
from imladris.cli.output import emit, state, table

app = typer.Typer(
    name="categories",
    help="Categories: the closed list an Event or Observation may be filed under",
    no_args_is_help=True,
)


def _render(items: list[dict[str, Any]]) -> str:
    if not items:
        return "No categories"
    rows = [
        (c["name"], c["subject"], c["kind"] or "-", "retired" if c["retired"] else "active")
        for c in items
    ]
    return table(rows, ["CATEGORY", "SUBJECT", "KIND", "STATUS"])


@app.command("list")
def list_(
    ctx: typer.Context,
    subject: Annotated[str | None, typer.Option(help="event or observation")] = None,
    kind: Annotated[str | None, typer.Option(help="Observation kind, e.g. host")] = None,
    include_retired: Annotated[bool, typer.Option(help="Also list retired Categories")] = False,
) -> None:
    """List Categories; retired ones are hidden unless --include-retired."""
    st = state(ctx)
    raw = {"subject": subject, "kind": kind, "include_retired": "true" if include_retired else None}
    params = {k: v for k, v in raw.items() if v is not None}
    emit(st, st.api.get("/categories", params=params), _render)


@app.command("set")
def set_(
    ctx: typer.Context,
    category: Annotated[str | None, typer.Argument(help="Category name")] = None,
    incident: Annotated[str, typer.Option("--incident", help="Incident code")] = "",
    codes: Annotated[
        list[str] | None, typer.Option("--code", help="Record code, repeatable")
    ] = None,
    filter_: Annotated[str | None, typer.Option("--filter", help="Observation filter")] = None,
    type_: Annotated[str | None, typer.Option("--type", help="events or observations")] = None,
    clear: Annotated[bool, typer.Option("--clear", help="Remove the Category")] = False,
) -> None:
    """Set (or --clear) the Category of many Events or Observations at once (max 500)."""
    if not incident:
        raise typer.BadParameter("--incident is required")
    if clear == (category is not None):
        raise typer.BadParameter("give a CATEGORY or --clear")
    selection = bulk_selection(codes, filter_, type_)
    if selection["type"] not in ("events", "observations"):
        raise typer.BadParameter("Categories apply to events and observations only")
    body = {**selection, "category": None if clear else category}
    st = state(ctx)
    emit(st, st.api.post(incident_path(incident, "bulk/category"), body), render_bulk)
