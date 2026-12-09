from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="redaction",
    help="Redaction reviews: what a Purge may have left quoting removed content",
    no_args_is_help=True,
)

INCIDENT = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")


def _status(review: dict[str, Any]) -> str:
    if review["cleared_at"]:
        return f"cleared by {review['cleared_by']}: {review['note']}"
    return "open"


@app.command("list")
def list_(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    all_: Annotated[bool, typer.Option("--all", help="Include cleared reviews")] = False,
) -> None:
    """List the Incident's open redaction reviews (a Purge removed content they may quote)."""
    st = state(ctx)
    rows = all_rows(
        st.api, f"/incidents/{incident}/redaction-reviews", {} if all_ else {"open": "1"}
    )
    emit(
        st,
        rows,
        lambda reviews: table(
            [
                (
                    r["id"],
                    r["subject_reference"],
                    r["purged_reference"],
                    utc(r["opened_at"]),
                    _status(r),
                )
                for r in reviews
            ],
            ["ID", "LOOK AT", "PURGED", "OPENED", "STATUS"],
        ),
    )


@app.command()
def clear(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    review_id: Annotated[str, typer.Argument(metavar="REVIEW_ID", help="Id from `redaction list`")],
    note: Annotated[
        str, typer.Option("--note", help="What you decided: revised it, or nothing to redact")
    ],
) -> None:
    """Clear a redaction review (Reviewers only; an Agent cannot)."""
    st = state(ctx)
    cleared = st.api.post(
        f"/incidents/{incident}/redaction-reviews/{review_id}/clear", {"note": note}
    )
    emit(
        st,
        cleared,
        lambda r: f"Cleared {r['subject_reference']} ({r['purged_reference']}): {r['note']}",
    )
