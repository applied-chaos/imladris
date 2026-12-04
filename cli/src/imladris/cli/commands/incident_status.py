from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="incident-status",
    help="Incident Status: open, contained, eradicated, recovered, closed (a Lead changes it)",
    no_args_is_help=True,
)

Note = Annotated[str, typer.Option(help="Recorded on the Timeline and in the audit")]
Version = Annotated[int, typer.Option(help="The version you read (see `incident-status show`)")]


def _changes(st: Any, code: str) -> list[dict[str, Any]]:
    timeline = st.api.get(f"/incidents/{code}/timeline", params={"kind": "incident_status"})
    changes: list[dict[str, Any]] = timeline["events"]
    return changes


def _render(view: dict[str, Any]) -> str:
    i = view["incident"]
    head = f"{i['code']} is {i['status']} (version {i['version']})"
    if i["status"] == "closed":
        head += ", read-only until a Lead reopens it"
        period = i.get("retention")
        if period:
            expires = utc(period["expires_at"])[:10]
            head += f"\nRetention Period {period['years']} years, expires {expires}"
    if not view["changes"]:
        return head
    rows = [
        (c["code"], utc(c["recorded_time"]), c["author"], c["description"]) for c in view["changes"]
    ]
    return f"{head}\n\n{table(rows, ['EVENT', 'WHEN', 'BY', 'CHANGE'])}"


def _change(
    ctx: typer.Context,
    code: str,
    status: str,
    note: str,
    version: int,
    retention_years: int | None = None,
) -> None:
    st = state(ctx)
    body: dict[str, Any] = {"status": status, "version": version, "reason": note}
    if retention_years is not None:
        body["retention_years"] = retention_years
    emit(
        st,
        st.api.post(f"/incidents/{code}/status", body),
        lambda i: f"{code} is now {i['status']} (version {i['version']})",
    )


@app.command()
def show(ctx: typer.Context, code: str) -> None:
    """Show the Incident Status and every change to it."""
    st = state(ctx)
    view = {"incident": st.api.get(f"/incidents/{code}"), "changes": _changes(st, code)}
    emit(st, view, _render)


@app.command("set")
def set_(
    ctx: typer.Context,
    code: str,
    to: Annotated[str, typer.Argument(help="open, contained, eradicated, recovered or closed")],
    version: Version,
    note: Note = "",
    retention_years: Annotated[
        int | None,
        typer.Option(help="1, 2, 3 or 5 when closing; the system default if omitted"),
    ] = None,
) -> None:
    """Move the Incident to another status; the change becomes an Event on the Timeline.
    Closing makes it read-only for everyone until a Lead reopens it, and starts its Retention
    Period."""
    _change(ctx, code, to, note, version, retention_years)


@app.command()
def reopen(
    ctx: typer.Context,
    code: str,
    version: Version,
    note: Note = "",
    to: Annotated[str, typer.Option(help="The status to reopen into")] = "open",
) -> None:
    """Reopen a closed Incident (Lead only)."""
    _change(ctx, code, to, note, version)
