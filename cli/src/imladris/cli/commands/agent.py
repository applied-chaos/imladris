from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="agent",
    help="Agents and their tokens (Administrators)",
    no_args_is_help=True,
)

AGENT_ID = typer.Argument(metavar="AGENT_ID", help="Agent id from `agent list`")
DEFAULT_TRACK = Annotated[
    str | None,
    typer.Option(
        "--default-track",
        help="Track the Agent's Observations sit on unless they or their source say otherwise",
    ),
]
SCOPES = {"read": "agent:read", "write": "agent:write"}


@app.command("list")
def list_(ctx: typer.Context) -> None:
    """List every Agent with its live tokens and open Runs."""
    st = state(ctx)
    rows = all_rows(st.api, "/agents")
    emit(
        st,
        rows,
        lambda agents: table(
            [
                (
                    a["id"],
                    a["username"],
                    a["display_name"],
                    a["active_tokens"],
                    a["open_runs"],
                    a["default_track"] or "-",
                )
                for a in agents
            ],
            ["ID", "USERNAME", "NAME", "TOKENS", "OPEN RUNS", "TRACK"],
        ),
    )


@app.command()
def create(
    ctx: typer.Context,
    username: Annotated[str, typer.Argument(help="Lower case, starts with a letter")],
    name: Annotated[str, typer.Option("--name", help="Display name")],
    default_track: DEFAULT_TRACK = None,
) -> None:
    """Create an Agent: no access until granted a Role, no way in until it has a token."""
    st = state(ctx)
    body = {"username": username, "display_name": name}
    if default_track:
        body["default_track"] = default_track
    created = st.api.post("/agents", body)
    emit(st, created, lambda a: f"Created {a['username']}  id {a['id']}")


@app.command("set-track")
def set_track(
    ctx: typer.Context,
    agent_id: Annotated[str, AGENT_ID],
    track: Annotated[str, typer.Argument(help="A timeline track, or `none` to clear the default")],
) -> None:
    """Set the track an Agent's new Observations default to; stored Observations keep theirs."""
    st = state(ctx)
    changed = st.api.patch(
        f"/agents/{agent_id}", {"default_track": None if track == "none" else track}
    )
    emit(st, changed, lambda a: f"{a['username']} default track: {a['default_track'] or 'none'}")


@app.command()
def tokens(ctx: typer.Context, agent_id: Annotated[str, AGENT_ID]) -> None:
    """List an Agent's tokens, revoked ones included (never the secrets)."""
    st = state(ctx)
    rows = all_rows(st.api, f"/agents/{agent_id}/tokens")

    def render(held: list[dict[str, Any]]) -> str:
        return table(
            [
                (
                    t["name"],
                    ",".join(t["scopes"]),
                    "revoked" if t["revoked"] else "live",
                    utc(t["created_at"]),
                    utc(t["expires_at"]) if t["expires_at"] else "-",
                    t["id"],
                )
                for t in held
            ],
            ["NAME", "SCOPES", "STATE", "CREATED (UTC)", "EXPIRES (UTC)", "ID"],
        )

    emit(st, rows, render)


@app.command()
def token(
    ctx: typer.Context,
    agent_id: Annotated[str, AGENT_ID],
    name: Annotated[str, typer.Argument(help="What the token is for")],
    scope: Annotated[
        str, typer.Option("--scope", help="read (GET only) or write (reads and writes)")
    ] = "read",
) -> None:
    """Issue a token. The secret is printed once; store it as IMLADRIS_TOKEN for the Agent."""
    if scope not in SCOPES:
        raise typer.BadParameter("must be read or write", param_hint="--scope")
    st = state(ctx)
    issued = st.api.post(f"/agents/{agent_id}/tokens", {"name": name, "scopes": [SCOPES[scope]]})
    emit(
        st,
        issued,
        lambda i: (
            f"{i['token']}\nStore this secret now: it will not be shown again.\n"
            f"Token id {i['details']['id']}  scopes {','.join(i['details']['scopes'])}"
        ),
    )


@app.command()
def revoke(
    ctx: typer.Context,
    agent_id: Annotated[str, AGENT_ID],
    token_id: Annotated[str, typer.Argument(metavar="TOKEN_ID", help="Id from `agent tokens`")],
) -> None:
    """Revoke a token now."""
    st = state(ctx)
    st.api.delete(f"/agents/{agent_id}/tokens/{token_id}")
    if not st.as_json:
        typer.echo(f"Revoked {token_id}")
