from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli import exports
from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(name="incidents", help="Incidents you are a member of", no_args_is_help=True)


def _render_list(incidents: list[dict[str, Any]]) -> str:
    rows = [
        (
            i["code"],
            i["title"],
            i["status"],
            i["your_role"],
            utc(i["last_activity_at"]),
            i["counts"].get("members", 0),
        )
        for i in incidents
    ]
    return table(rows, ["CODE", "TITLE", "STATUS", "YOUR ROLE", "LAST ACTIVITY", "MEMBERS"])


def _render_one(i: dict[str, Any]) -> str:
    head = f"{i['code']}  {i['title']}\n{i['status']} · your role: {i['your_role']}"
    if "version" in i:
        head += f" · version {i['version']} · TLP {i['default_tlp']} · PAP {i['default_pap']}"
    return f"{head}\n{i['summary']}"


def _member(spec: str) -> dict[str, str]:
    username, sep, role = spec.rpartition(":")
    if not sep or not username:
        fail(f"--member must be username:role, got {spec!r}")
    return {"username": username, "role": role}


@app.command("list")
def list_(
    ctx: typer.Context,
    status: Annotated[str | None, typer.Option(help="Only this Incident Status")] = None,
) -> None:
    """List Incidents you are a member of, most recent activity first."""
    st = state(ctx)
    incidents = [i for i in st.api.get("/incidents") if status in (None, i["status"])]
    emit(st, incidents, _render_list)


@app.command()
def create(
    ctx: typer.Context,
    title: str,
    summary: Annotated[str, typer.Option(help="What was reported, and by whom")] = "",
    member: Annotated[
        list[str] | None, typer.Option(help="Initial member as username:role; repeatable")
    ] = None,
    tlp: Annotated[
        str | None, typer.Option(help="Default TLP; the system default if omitted")
    ] = None,
    pap: Annotated[
        str | None, typer.Option(help="Default PAP; the system default if omitted")
    ] = None,
) -> None:
    """Open an Incident. You become its Lead."""
    st = state(ctx)
    body: dict[str, Any] = {
        "title": title,
        "summary": summary,
        "members": [_member(m) for m in member or []],
    }
    if tlp:
        body["default_tlp"] = tlp
    if pap:
        body["default_pap"] = pap
    emit(st, st.api.post("/incidents", body), _render_one)


@app.command()
def show(ctx: typer.Context, code: str) -> None:
    """Show one Incident."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{code}"), _render_one)


@app.command()
def update(
    ctx: typer.Context,
    code: str,
    version: Annotated[int, typer.Option(help="The version you read (see `incidents show`)")],
    title: Annotated[str | None, typer.Option()] = None,
    summary: Annotated[str | None, typer.Option()] = None,
    tlp: Annotated[str | None, typer.Option(help="Default TLP")] = None,
    pap: Annotated[str | None, typer.Option(help="Default PAP")] = None,
) -> None:
    """Change an Incident (Lead only). A stale --version is refused with the current record."""
    st = state(ctx)
    changes = {"title": title, "summary": summary, "default_tlp": tlp, "default_pap": pap}
    body = {"version": version, **{k: v for k, v in changes.items() if v is not None}}
    emit(st, st.api.patch(f"/incidents/{code}", body), _render_one)


@app.command()
def audit(
    ctx: typer.Context,
    code: str,
    limit: Annotated[int, typer.Option(help="Most recent entries to show")] = 50,
) -> None:
    """Show an Incident's audit log, newest first."""
    st = state(ctx)
    entries = st.api.get(f"/incidents/{code}/audit", params={"limit": limit})
    rows = [(utc(e["occurred_at"]), e["author"], e["entity_type"], e["action"]) for e in entries]
    emit(st, entries, lambda _: table(rows, ["TIME", "AUTHOR", "RECORD", "ACTION"]))


@app.command()
def export(
    ctx: typer.Context,
    code: str,
    output: Annotated[
        Path | None, typer.Option(help="File to write (default: ./<code>-bundle.json)")
    ] = None,
    timeout: Annotated[int, typer.Option(help="Seconds to wait for the export job")] = 600,
) -> None:
    """Export the whole Incident as an Import Bundle (Lead only, no Export Ceiling). Evidence
    bytes are not in it: upload the same Evidence to the new Incident, then `imports push`."""
    st = state(ctx)
    base = f"/incidents/{code}/bundle-exports"
    job = exports.await_job(st, base, st.api.post(base, {}), timeout)
    exports.save(st, base, job, output or Path(f"{code}-bundle.json"))
