from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="purge",
    help="Administrator Purge: remove an Incident, Evidence Item or Observation (tombstone stays)",
    no_args_is_help=True,
)


def _line(p: dict[str, Any]) -> str:
    done = f"complete {utc(p['completed_at'])}" if p["complete"] else "running"
    return (
        f"{p['reference']} {p['subject_reference']} ({p['incident_reference']})  {done}  "
        f"by {p['requested_by']}  "
        f"{p['purged_records']} record(s) purged  id {p['id']}"
    )


def _render(p: dict[str, Any]) -> str:
    text = f"{_line(p)}\nreason: {p['reason']}"
    if p["last_error"]:
        text += f"\nlast error: {p['last_error']}"
    if not p["complete"]:
        text += (
            "\nThe Purge runs in the background; run this command again to resume it if it stops."
        )
    return text


@app.command()
def start(
    ctx: typer.Context,
    subject: Annotated[
        str,
        typer.Argument(
            help="Reference of an Incident, Evidence Item or Observation: INC-3, EVD-90, OBS-900"
        ),
    ],
    reason: Annotated[
        str, typer.Option("--reason", help="Why (kept on the tombstone and audited)")
    ],
    confirm: Annotated[str, typer.Option("--confirm", help="Type the reference again to confirm")],
) -> None:
    """Purge a record for good (Administrators who are people; never an Agent).

    Removes the content: Evidence bytes in every S3 version (unless another Evidence Item
    shares them), Observation content, and for an Incident everything it owns. Tombstones
    keep the id, reference, digest, who, when and why. Assertions that rested on it show
    "support purged". Asking again for an unfinished Purge resumes it.
    """
    st = state(ctx)
    emit(
        st,
        st.api.post("/purges", {"subject": subject, "reason": reason, "confirm": confirm}),
        _render,
    )


@app.command("list")
def list_(ctx: typer.Context) -> None:
    """List Purges, newest first."""
    st = state(ctx)
    rows = all_rows(st.api, "/purges")

    def render(items: list[dict[str, Any]]) -> str:
        if not items:
            return "No Purges."
        return table(
            [
                (
                    p["reference"],
                    p["subject_reference"],
                    p["subject"],
                    "yes" if p["complete"] else "no",
                    p["requested_by"],
                    utc(p["requested_at"]),
                    p["id"],
                )
                for p in items
            ],
            ["PURGE", "RECORD", "KIND", "COMPLETE", "BY", "REQUESTED (UTC)", "ID"],
        )

    emit(st, rows, render)


@app.command()
def show(
    ctx: typer.Context,
    purge_id: Annotated[str, typer.Argument(metavar="ID", help="Purge id from `purge list`")],
) -> None:
    """Show one Purge, its reason and how far it has got."""
    st = state(ctx)
    emit(st, st.api.get(f"/purges/{purge_id}"), _render)
