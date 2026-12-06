from typing import Annotated, Any

import typer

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
    raw = {"subject": subject, "kind": kind, "include_retired": include_retired or None}
    params = {k: v for k, v in raw.items() if v is not None}
    if include_retired:
        params["include_retired"] = "true"
    emit(st, st.api.get("/categories", params=params), _render)
