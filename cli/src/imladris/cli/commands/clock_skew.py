from typing import Annotated, Any

import typer

from imladris.cli.options import RecordVersion
from imladris.cli.output import emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="clock-skew",
    help="Clock-skew Corrections: how far a source's clock was off, applied when times are shown",
    no_args_is_help=True,
)

INCIDENT = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")


def _render(c: dict[str, Any]) -> str:
    return (
        f"{c['id']}  {c['source']} ({c['source_name']})  {c['offset_seconds']:+d} s\n"
        f"Applies to times from {utc(c['valid_from'])} until {utc(c['valid_until'])}\n"
        f"Why: {c['rationale']}\nVersion {c['version']}, recorded by {c['recorded_by'] or '-'}"
    )


@app.command("list")
def list_(ctx: typer.Context, incident: Annotated[str, INCIDENT]) -> None:
    """List the Incident's live Clock-skew Corrections."""
    st = state(ctx)
    rows = all_rows(st.api, f"/incidents/{incident}/clock-skew-corrections")
    emit(
        st,
        rows,
        lambda cs: table(
            [
                (
                    c["id"],
                    c["source"],
                    f"{c['offset_seconds']:+d} s",
                    f"{utc(c['valid_from'])} to {utc(c['valid_until'])}",
                    c["version"],
                    c["rationale"][:50],
                )
                for c in cs
            ],
            ["ID", "SOURCE", "OFFSET", "WINDOW", "VERSION", "WHY"],
        ),
    )


@app.command()
def add(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    source: Annotated[
        str,
        typer.Argument(
            metavar="SOURCE",
            help="Evidence Item (EVD-1) of the Incident, or Entity (ENT-1: applies to "
            "Observations linking it with role `source`)",
        ),
    ],
    offset: Annotated[
        int,
        typer.Option(
            "--offset-seconds",
            help="Seconds to add to a stored time to get the real one "
            "(a clock 4 minutes fast: -240)",
        ),
    ],
    valid_from: Annotated[
        str, typer.Option("--from", help="Start of the window in stored time, ISO 8601 with zone")
    ],
    valid_until: Annotated[
        str, typer.Option("--until", help="End of the window (exclusive), ISO 8601 with zone")
    ],
    why: Annotated[str, typer.Option("--why", help="Rationale (required)")],
) -> None:
    """Record a Clock-skew Correction.

    Views shift times in the window and mark them; stored times never change.
    """
    st = state(ctx)
    body = {
        "source": source,
        "offset_seconds": offset,
        "valid_from": valid_from,
        "valid_until": valid_until,
        "rationale": why,
    }
    emit(
        st,
        st.api.post(f"/incidents/{incident}/clock-skew-corrections", body),
        lambda c: f"Recorded {_render(c)}",
    )


@app.command()
def revise(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    correction: Annotated[str, typer.Argument(metavar="ID", help="Correction id from `list`")],
    version: RecordVersion,
    offset: Annotated[int | None, typer.Option("--offset-seconds")] = None,
    valid_from: Annotated[str | None, typer.Option("--from")] = None,
    valid_until: Annotated[str | None, typer.Option("--until")] = None,
    why: Annotated[str | None, typer.Option("--why")] = None,
) -> None:
    """Change a correction's offset, window or rationale (not its source).

    A stale version is refused with the current correction.
    """
    st = state(ctx)
    changes = {
        "offset_seconds": offset,
        "valid_from": valid_from,
        "valid_until": valid_until,
        "rationale": why,
    }
    body: dict[str, Any] = {
        "version": version,
        **{k: v for k, v in changes.items() if v is not None},
    }
    emit(
        st,
        st.api.patch(f"/incidents/{incident}/clock-skew-corrections/{correction}", body),
        lambda c: f"Revised {_render(c)}",
    )


@app.command()
def revoke(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    correction: Annotated[str, typer.Argument(metavar="ID", help="Correction id from `list`")],
    version: RecordVersion,
) -> None:
    """Withdraw a correction; views stop applying it. It stays in the audit log."""
    st = state(ctx)
    st.api.delete(
        f"/incidents/{incident}/clock-skew-corrections/{correction}", params={"version": version}
    )
    if not st.as_json:
        typer.echo(f"Revoked {correction}")
