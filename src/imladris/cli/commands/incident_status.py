from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="incident-status",
    help="Incident Status: open, contained, eradicated, recovered, closed (a Lead changes it)",
    no_args_is_help=True,
)

Note = Annotated[str, typer.Option(help="Recorded on the Timeline and in the audit; required")]


def _render(s: dict[str, Any]) -> str:
    reached = {p["status"]: p["reached_at"] for p in s["phases"]}
    lines = [
        f"{s['status']} since {utc(s['since'])}"
        + (f", next: {s['next']}" if s["next"] else ", read-only until a Lead reopens it")
    ]
    if s["retention"]:
        r = s["retention"]
        expires = utc(r["expires_at"])[:10]
        lines.append(
            f"Retention Period {r['years']} years, set by {r['set_by']}, expires {expires}"
        )
    lines.append(
        table(
            [
                (
                    p["status"],
                    p["state"],
                    utc(reached[p["status"]]) if reached[p["status"]] else "not yet",
                )
                for p in s["phases"]
            ],
            ["PHASE", "STATE", "REACHED"],
        )
    )
    if s["changes"]:
        lines.append("")
        lines.append(
            table(
                [
                    (
                        c["event"],
                        utc(c["at"]),
                        f"{c['from_status']} -> {c['to_status']}",
                        c["by"],
                        c["note"],
                    )
                    for c in s["changes"]
                ],
                ["EVENT", "WHEN", "CHANGE", "BY", "NOTE"],
            )
        )
    return "\n".join(lines)


@app.command()
def show(ctx: typer.Context, code: str) -> None:
    """Show the Incident Status, when each phase was reached and every change."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{code}/status"), _render)


@app.command("set")
def set_(
    ctx: typer.Context,
    code: str,
    to: Annotated[str, typer.Argument(help="The next phase")],
    note: Note,
    retention_years: Annotated[
        int | None, typer.Option(help="Retention Period when closing: 1, 2, 3 or 5")
    ] = None,
) -> None:
    """Move the Incident to its next phase; the change becomes an Event on the Timeline."""
    st = state(ctx)
    body: dict[str, Any] = {"to": to, "note": note}
    if retention_years is not None:
        body["retention_years"] = retention_years
    done = st.api.post(f"/incidents/{code}/status", body)
    emit(st, done, lambda s: f"{code} is now {s['status']} ({s['changes'][0]['event']})")


@app.command()
def reopen(ctx: typer.Context, code: str, note: Note) -> None:
    """Reopen a closed Incident."""
    st = state(ctx)
    done = st.api.post(f"/incidents/{code}/status/reopen", {"note": note})
    emit(st, done, lambda s: f"{code} reopened ({s['changes'][0]['event']})")
