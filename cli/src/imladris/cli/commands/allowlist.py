from typing import Annotated, Any

import typer

from imladris.cli.options import RecordVersion
from imladris.cli.output import emit, state, table

app = typer.Typer(
    name="allowlist",
    help="Sign-in allowlist (Admin): who may sign in, and who is an Admin",
    no_args_is_help=True,
)


def _qualified(entry: dict[str, Any]) -> str:
    provider = entry.get("provider")
    return f"{provider}:{entry['value']}" if provider else str(entry["value"])


def _render_entry(entry: dict[str, Any]) -> str:
    admin = "Admin" if entry["is_admin"] else "-"
    return (
        f"{_qualified(entry)}  {entry['kind']}  {admin}  "
        f"id {entry['id']}  version {entry['version']}"
    )


def _render(data: dict[str, Any]) -> str:
    rows = [
        (
            _qualified(e),
            e["kind"],
            "yes" if e["is_admin"] else "-",
            e["source"],
            e["id"] or "-",
            e["version"] or "-",
        )
        for e in data["entries"]
    ]
    head = ["VALUE", "KIND", "ADMIN", "SOURCE", "ID", "VERSION"]
    primary = data["primary"] or "none"
    providers = ", ".join(data["providers"])
    return f"{table(rows, head)}\n\nPrimary provider: {primary}. Providers: {providers}"


def _parse(value: str) -> dict[str, Any]:
    """Mirror the server's environment parsing: `@` is an email, `provider:name` a username."""
    text = value.strip().lower()
    if "@" in text:
        return {"kind": "email", "value": text}
    provider, _, name = text.partition(":")
    if provider and name:
        return {"kind": "username", "provider": provider, "value": name}
    return {"kind": "username", "value": text}


@app.command("list")
def list_(ctx: typer.Context) -> None:
    """List allowlist entries, including read-only ones from the environment."""
    st = state(ctx)
    emit(st, st.api.get("/settings/allowlist"), _render)


@app.command()
def add(
    ctx: typer.Context,
    value: Annotated[
        str,
        typer.Argument(
            help="An email (contains @), provider:username, or a username on the primary provider"
        ),
    ],
    admin: Annotated[bool, typer.Option("--admin", help="Make them an Admin")] = False,
) -> None:
    """Allow someone to sign in."""
    st = state(ctx)
    entry = st.api.post("/settings/allowlist", {**_parse(value), "is_admin": admin})
    emit(st, entry, lambda e: f"Added {_render_entry(e)}")


@app.command()
def admin(
    ctx: typer.Context,
    entry_id: Annotated[str, typer.Argument(metavar="ID", help="Entry id from `allowlist list`")],
    version: RecordVersion,
    on: Annotated[bool, typer.Option("--on/--off", help="Grant or remove Admin")],
) -> None:
    """Grant or remove Admin on an entry."""
    st = state(ctx)
    entry = st.api.patch(f"/settings/allowlist/{entry_id}", {"version": version, "is_admin": on})
    emit(st, entry, lambda e: f"Updated {_render_entry(e)}")


@app.command()
def remove(
    ctx: typer.Context,
    entry_id: Annotated[str, typer.Argument(metavar="ID", help="Entry id from `allowlist list`")],
    version: RecordVersion,
) -> None:
    """Remove an entry. Environment entries cannot be removed."""
    st = state(ctx)
    st.api.delete(f"/settings/allowlist/{entry_id}", params={"version": version})
    if not st.as_json:
        typer.echo(f"Removed {entry_id}")
