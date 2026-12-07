from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.commands import timeline as tl
from imladris.cli.options import FILTER_LISTS, find_saved, incident_path, saved_filters
from imladris.cli.output import emit, state, table

app = typer.Typer(
    name="filters",
    help="Saved filters of any list: the query or Timeline options, with columns",
    no_args_is_help=True,
)


def _list_name(value: str) -> str:
    if value not in FILTER_LISTS:
        raise typer.BadParameter(f"one of {', '.join(FILTER_LISTS)}")
    return value


ListName = Annotated[
    str,
    typer.Option(
        "--list", parser=_list_name, metavar="LIST", help=f"One of {', '.join(FILTER_LISTS)}"
    ),
]


def _path(code: str) -> str:
    return incident_path(code, "filters")


@app.command("list")
def list_(ctx: typer.Context, code: str, list_name: ListName) -> None:
    """List the saved filters of one list."""
    st = state(ctx)

    def render(items: list[dict[str, Any]]) -> str:
        rows = [
            (f["name"], f.get("version", "-"), f.get("query") or "-", f["saved_by"]) for f in items
        ]
        return table(rows, ["NAME", "VERSION", "QUERY", "BY"])

    emit(st, saved_filters(st, code, list_name), render)


@app.command()
def save(
    ctx: typer.Context,
    code: str,
    name: str,
    list_name: ListName,
    filter_: Annotated[
        str | None,
        typer.Option(
            "--filter", help="Filter text; on the timeline list, beside the other options"
        ),
    ] = None,
    columns: tl.Columns = None,
    review_state: tl.States = None,
    host: tl.Hosts = None,
    user_account: tl.Accounts = None,
    time_from: tl.From = None,
    time_to: tl.To = None,
    kind: Annotated[
        list[str] | None, typer.Option("--kind", help="Timeline only; repeatable")
    ] = None,
    text: Annotated[str | None, typer.Option(help="Timeline only")] = None,
    threat_actor: Annotated[str | None, typer.Option(help="Timeline only")] = None,
    attack_pattern: Annotated[str | None, typer.Option(help="Timeline only")] = None,
    author: Annotated[str | None, typer.Option(help="Timeline only")] = None,
    citations: Annotated[
        str | None, typer.Option(help="Timeline only: all, cites, without")
    ] = None,
    actor: Annotated[
        list[str] | None, typer.Option("--actor", help="Timeline only: Actor side; repeatable")
    ] = None,
    basis: Annotated[
        list[str] | None, typer.Option("--basis", help="Timeline only: Basis; repeatable")
    ] = None,
    facts: Annotated[
        bool, typer.Option("--facts", help="Timeline only: measured and accepted")
    ] = False,
) -> None:
    """Save a filter under a name, replacing the one of that name if there is one."""
    st = state(ctx)
    structured = tl.build_filter(
        review_state,
        host,
        user_account,
        time_from,
        time_to,
        kind,
        text,
        threat_actor,
        attack_pattern,
        author,
        citations,
        actor,
        basis,
        facts,
    )
    body: dict[str, Any] = {"name": name}
    if list_name == "timeline":
        body["filters"] = {**structured, **({"filter": filter_} if filter_ else {})}
    else:
        if structured:
            fail("The structured options are for the timeline list; use --filter")
        if not filter_:
            fail("Give --filter")
        body["query"] = filter_
    if columns:
        body["columns"] = [c.strip() for c in columns.split(",") if c.strip()]
    found = find_saved(st, code, list_name, name)
    if found is None:
        made = st.api.post(_path(code), {"list": list_name, **body})
        emit(st, made, lambda f: f"Saved filter {f['name']}")
    else:
        body["name"] = found["name"]
        body["version"] = found["version"]
        done = st.api.put(f"{_path(code)}/{found['id']}", body)
        emit(st, done, lambda f: f"Updated filter {f['name']}")


@app.command()
def delete(
    ctx: typer.Context,
    code: str,
    name: str,
    list_name: ListName,
    version: Annotated[
        int | None,
        typer.Option("--version", help="Version of the saved filter (default: as listed now)"),
    ] = None,
) -> None:
    """Delete a saved filter."""
    st = state(ctx)
    found = find_saved(st, code, list_name, name)
    if found is None:
        fail(f"No saved filter named {name!r} for the {list_name} list")
    st.api.delete(
        f"{_path(code)}/{found['id']}",
        params={"version": found["version"] if version is None else version},
    )
    typer.echo(f"Deleted saved filter {found['name']}")
