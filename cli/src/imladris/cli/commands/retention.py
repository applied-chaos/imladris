import time
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc

POLL_SECONDS = 1.0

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
            c.get("version") or "-",
        )
        for c in data["closed"]
    ]
    head = ["CODE", "TITLE", "CLOSED", "SET BY", "RETENTION", "EXPIRES", "PURGE", "VERSION"]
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


@app.command("set")
def set_(
    ctx: typer.Context,
    code: str,
    years: Annotated[int, typer.Argument(help="1, 2, 3 or 5; counted from when it was closed")],
    version: Annotated[int, typer.Option(help="The period's version (see `retention show`)")],
) -> None:
    """Change the Retention Period of one closed Incident. A Lead sets it on closing with
    `incident-status set ... closed --retention-years`."""
    st = state(ctx)
    done = st.api.put(f"/admin/retention/incidents/{code}", {"years": years, "version": version})

    def render(overview: dict[str, Any]) -> str:
        row = next(c for c in overview["closed"] if c["code"] == code)
        return (
            f"{code} Retention Period is now {row['years']} years, "
            f"expires {utc(row['expires_at'])[:10]}"
        )

    emit(st, done, render)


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


def _await(st: Any, code: str, timeout: int) -> dict[str, Any]:
    """The Purge runs as a job: poll the overview until its tombstone says the bytes are gone."""
    deadline = time.monotonic() + timeout
    while True:
        overview = st.api.get("/admin/retention")
        for tombstone in overview["tombstones"]:
            if tombstone["code"] == code and tombstone["bytes_removed"]:
                done: dict[str, Any] = tombstone
                return done
        if time.monotonic() >= deadline:
            fail(f"The Purge of {code} has not finished; repeat `retention purge` to resume it")
        time.sleep(POLL_SECONDS)


@app.command()
def purge(
    ctx: typer.Context,
    code: str,
    confirm: Annotated[str, typer.Option(help="The Incident code again, to confirm")],
    wait: Annotated[bool, typer.Option(help="Wait for the Purge job to finish")] = True,
    timeout: Annotated[int, typer.Option(help="Seconds to wait")] = 600,
) -> None:
    """Purge an expired closed Incident. Irreversible; repeat it to finish a partial purge."""
    st = state(ctx)
    queued = st.api.post(f"/admin/retention/incidents/{code}/purge", {"confirm": confirm})
    if not wait:
        emit(st, queued, lambda q: f"Purge of {q['code']} queued")
        return
    emit(st, _await(st, code, timeout), _render_tombstone)
