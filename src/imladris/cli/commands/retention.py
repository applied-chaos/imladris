from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="retention",
    help="Retention Periods and Purge (Admin): metadata only, never an Incident's contents",
    no_args_is_help=True,
)


def _render(data: dict[str, Any]) -> str:
    rows = [
        (
            c["code"],
            c["title"],
            utc(c["closed_at"]),
            c["set_by"],
            f"{c['years']} years",
            utc(c["expires_at"])[:10],
            c["purge"].replace("_", " "),
        )
        for c in data["closed"]
    ]
    head = ["CODE", "TITLE", "CLOSED", "SET BY", "RETENTION", "EXPIRES", "PURGE"]
    return f"{table(rows, head)}\n\nDefault Retention Period: {data['default_years']} years"


def _render_tombstone(t: dict[str, Any]) -> str:
    return "\n".join(
        [
            f"{t['code']}  {t['title']}",
            f"Opened {utc(t['opened_at'])}, closed {utc(t['closed_at'])}, "
            f"purged {utc(t['purged_at'])} by {t['purged_by']}",
            f"Hash manifest: {len(t['manifest'])} Evidence hashes, sha256 {t['manifest_sha256']}",
            "Bytes removed" if t["bytes_removed"] else "Bytes still to remove: repeat the purge",
        ]
    )


@app.command()
def show(ctx: typer.Context) -> None:
    """List closed Incidents with their Retention Periods and Purge state."""
    st = state(ctx)
    emit(st, st.api.get("/admin/retention"), _render)


@app.command()
def default(
    ctx: typer.Context,
    years: Annotated[int, typer.Argument(help="1, 2, 3 or 5; applies to Incidents closed later")],
) -> None:
    """Set the default Retention Period."""
    st = state(ctx)
    done = st.api.put("/admin/retention/default", {"years": years})
    emit(st, done, lambda d: f"Default Retention Period is now {d['default_years']} years")


@app.command()
def preview(ctx: typer.Context, code: str) -> None:
    """Show what a Purge of a closed Incident would remove and keep."""
    st = state(ctx)
    p = st.api.get(f"/admin/retention/incidents/{code}/purge")

    def render(p: dict[str, Any]) -> str:
        data = ", ".join(f"{c['count']} {c['label']}" for c in p["case_data"])
        state_ = "eligible" if p["eligible"] else "not yet"
        return "\n".join(
            [
                f"{p['code']}  {p['title']}  {state_} (expires {utc(p['expires_at'])[:10]})",
                f"Removed: {p['evidence_items']} Evidence items, {p['evidence_bytes']} bytes; "
                f"{data}; Chain of Custody and audit entries",
                f"Kept: tombstone with {p['manifest_hashes']} Evidence hashes, "
                f"manifest sha256 {p['manifest_sha256']}",
            ]
        )

    emit(st, p, render)


@app.command()
def purge(
    ctx: typer.Context,
    code: str,
    confirm: Annotated[str, typer.Option(help="The Incident code again, to confirm")],
) -> None:
    """Purge an expired closed Incident. Irreversible; repeat it to finish a partial purge."""
    st = state(ctx)
    done = st.api.post(f"/admin/retention/incidents/{code}/purge", {"confirm": confirm})
    emit(st, done, _render_tombstone)
