from enum import StrEnum
from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc

app = typer.Typer(name="members", help="Who can see and change an Incident", no_args_is_help=True)


class Role(StrEnum):
    VIEWER = "viewer"
    ANALYST = "analyst"
    LEAD = "lead"


def _render(members: list[dict[str, Any]]) -> str:
    rows = [
        (m["username"], m["role"], m.get("version", ""), m["added_by"], utc(m["added_at"]))
        for m in members
    ]
    return table(rows, ["MEMBER", "ROLE", "VERSION", "ADDED BY", "ADDED AT"])


@app.command("list")
def list_(ctx: typer.Context, code: str) -> None:
    """List an Incident's members."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{code}/members"), _render)


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    username: str,
    role: Annotated[Role, typer.Option()] = Role.ANALYST,
) -> None:
    """Add a member (Lead only)."""
    st = state(ctx)
    emit(
        st, st.api.post(f"/incidents/{code}/members", {"username": username, "role": role}), _render
    )


VersionOption = Annotated[int, typer.Option(help="The member's version from `members list`")]


@app.command("set-role")
def set_role(
    ctx: typer.Context, code: str, username: str, role: Role, version: VersionOption
) -> None:
    """Change a member's role (Lead only). A stale --version is refused with the current member."""
    st = state(ctx)
    body = {"role": role, "version": version}
    emit(st, st.api.patch(f"/incidents/{code}/members/{username}", body), _render)


@app.command()
def remove(ctx: typer.Context, code: str, username: str, version: VersionOption) -> None:
    """Remove a member (Lead only). The membership is kept as a tombstone."""
    st = state(ctx)
    st.api.delete(f"/incidents/{code}/members/{username}", params={"version": version})
    if not st.as_json:
        typer.echo(f"Removed {username} from {code}")
