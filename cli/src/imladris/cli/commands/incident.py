from typing import Annotated, Any

import typer

from imladris.cli.options import RecordVersion
from imladris.cli.output import emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="incident",
    help="Incidents and who holds which Role on them",
    no_args_is_help=True,
)

ROLES = ("investigator", "reviewer", "blue_team_operator", "agent", "read_only_stakeholder")
REF = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")


def _render_incident(incident: dict[str, Any]) -> str:
    parent = incident["parent_reference"] or "-"
    roles = ", ".join(incident["roles"]) or "-"
    purged = "  PURGED" if incident["purged"] else ""
    return (
        f"{incident['reference']}  {incident['title']}{purged}\n"
        f"Under: {parent}\nYour roles: {roles}\n"
        f"Capabilities: {', '.join(incident['capabilities']) or '-'}\n"
        f"Created: {utc(incident['created_at'])}\n"
        f"{incident['summary'] or ''}"
    ).rstrip()


def _render_grant(grant: dict[str, Any]) -> str:
    where = f"inherited from {grant['incident_reference']}" if grant["inherited"] else "direct"
    who = f"{grant['username']}  {grant['role']}  {where}"
    return f"{who}  id {grant['id']}  version {grant['version']}"


@app.command("list")
def list_(ctx: typer.Context) -> None:
    """List the Incidents you may see (all of them for an Administrator)."""
    st = state(ctx)
    rows = all_rows(st.api, "/incidents")

    def render(incidents: list[dict[str, Any]]) -> str:
        return table(
            [
                (
                    i["reference"],
                    i["parent_reference"] or "-",
                    i["title"],
                    ", ".join(i["roles"]) or "-",
                )
                for i in incidents
            ],
            ["REFERENCE", "PARENT", "TITLE", "YOUR ROLES"],
        )

    emit(st, rows, render)


@app.command()
def show(ctx: typer.Context, incident: Annotated[str, REF]) -> None:
    """Show one Incident, with your Roles and Capabilities on it."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{incident}"), _render_incident)


@app.command()
def create(
    ctx: typer.Context,
    title: Annotated[str, typer.Argument(help="Incident title")],
    parent: Annotated[
        str | None,
        typer.Option(
            "--parent",
            help="Make a sub-incident of this one (Investigators); omit for top-level (Admins)",
        ),
    ] = None,
    summary: Annotated[str | None, typer.Option("--summary", help="Short description")] = None,
) -> None:
    """Create a top-level Incident (Administrator) or, with --parent, a sub-incident."""
    st = state(ctx)
    body = {"title": title, "summary": summary}
    path = "/incidents" if parent is None else f"/incidents/{parent}/sub-incidents"
    emit(st, st.api.post(path, body), lambda i: f"Created {i['reference']}  {i['title']}")


@app.command()
def grants(ctx: typer.Context, incident: Annotated[str, REF]) -> None:
    """List who holds which Role on an Incident, including Roles inherited from its ancestors."""
    st = state(ctx)
    rows = all_rows(st.api, f"/incidents/{incident}/grants")

    def render(held: list[dict[str, Any]]) -> str:
        return table(
            [
                (
                    g["username"],
                    g["role"],
                    g["incident_reference"],
                    "inherited" if g["inherited"] else "direct",
                    g["id"],
                    g["version"],
                )
                for g in held
            ],
            ["PERSON", "ROLE", "HELD ON", "SOURCE", "ID", "VERSION"],
        )

    emit(st, rows, render)


@app.command()
def grant(
    ctx: typer.Context,
    incident: Annotated[str, REF],
    username: Annotated[str, typer.Argument(help="Username of someone who has signed in")],
    role: Annotated[
        str, typer.Argument(help=f"One of: {', '.join(ROLES)}. Reviewer needs an Administrator")
    ],
) -> None:
    """Give someone a Role on an Incident and its sub-incidents."""
    st = state(ctx)
    held = st.api.post(f"/incidents/{incident}/grants", {"principal": username, "role": role})
    emit(st, held, lambda g: f"Granted {_render_grant(g)}")


@app.command()
def revoke(
    ctx: typer.Context,
    incident: Annotated[str, REF],
    grant_id: Annotated[
        str, typer.Argument(metavar="GRANT_ID", help="Grant id from `incident grants`")
    ],
    version: RecordVersion,
) -> None:
    """Revoke a Role Grant held directly on the Incident (revoke an inherited one where it sits)."""
    st = state(ctx)
    st.api.delete(f"/incidents/{incident}/grants/{grant_id}", params={"version": version})
    if not st.as_json:
        typer.echo(f"Revoked {grant_id}")
