from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="run",
    help="Agent Runs: open one before an Agent writes, close it when done",
    no_args_is_help=True,
)


def _render(run: dict[str, Any]) -> str:
    ended = f"{utc(run['closed_at'])} ({run['close_reason']})" if run["closed_at"] else "open"
    return (
        f"{run['id']}  {run['agent']}  {run['model']}\n"
        f"Purpose: {run['purpose']}\nIncident: {run['incident_reference'] or '-'}\n"
        f"Tools: {', '.join(run['tools']) or '-'}\nOpened: {utc(run['opened_at'])}\nState: {ended}"
    )


@app.command("open")
def open_(
    ctx: typer.Context,
    model: Annotated[str, typer.Option("--model", help="Model doing the work")],
    purpose: Annotated[str, typer.Option("--purpose", help="Why this Run exists")],
    tool: Annotated[list[str] | None, typer.Option("--tool", help="A tool in use; repeat")] = None,
    incident: Annotated[
        str | None, typer.Option("--incident", help="Incident the work is for (needs run.record)")
    ] = None,
) -> None:
    """Open a Run (Agents). Then `export IMLADRIS_RUN=<id>` so every write names it."""
    st = state(ctx)
    body: dict[str, Any] = {"model": model, "purpose": purpose, "tools": tool or []}
    if incident:
        body["incident"] = incident
    run = st.api.post("/agent-runs", body)
    emit(
        st,
        run,
        lambda r: f"Opened Run {r['id']}\nexport IMLADRIS_RUN={r['id']}",
    )


@app.command()
def close(
    ctx: typer.Context,
    run_id: Annotated[
        str | None,
        typer.Argument(metavar="RUN_ID", help="Defaults to IMLADRIS_RUN or --run"),
    ] = None,
) -> None:
    """Close a Run (Agents); closing a closed Run keeps how it first ended."""
    st = state(ctx)
    target = run_id or st.run
    if not target:
        fail("Name the Run to close: pass RUN_ID, --run or set IMLADRIS_RUN.")
    emit(
        st,
        st.api.post(f"/agent-runs/{target}/close", {}),
        lambda r: f"Closed Run {r['id']}\n{_render(r)}",
    )


@app.command("list")
def list_(ctx: typer.Context) -> None:
    """List your Runs (an Agent) or every Agent's (an Administrator), newest first."""
    st = state(ctx)
    rows = all_rows(st.api, "/agent-runs")
    emit(
        st,
        rows,
        lambda runs: table(
            [
                (
                    r["id"],
                    r["agent"],
                    r["model"],
                    r["incident_reference"] or "-",
                    "open" if r["closed_at"] is None else r["close_reason"],
                )
                for r in runs
            ],
            ["ID", "AGENT", "MODEL", "INCIDENT", "STATE"],
        ),
    )


@app.command()
def show(ctx: typer.Context, run_id: Annotated[str, typer.Argument(metavar="RUN_ID")]) -> None:
    """Show one Run."""
    st = state(ctx)
    emit(st, st.api.get(f"/agent-runs/{run_id}"), _render)
