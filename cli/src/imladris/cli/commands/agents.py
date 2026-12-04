from datetime import UTC, datetime, timedelta
from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="agents",
    help="Agent tokens: let an Agent propose claims in an Incident",
    no_args_is_help=True,
)


def _render(tokens: list[dict[str, Any]]) -> str:
    rows = [
        (
            t["id"],
            t["agent"],
            t["issued_by"],
            t.get("status", ""),
            t.get("version", ""),
            utc(t["last_used_at"]) if t["last_used_at"] else "never",
            utc(t["expires_at"]),
        )
        for t in tokens
    ]
    head = ["ID", "AGENT", "ISSUED BY", "STATUS", "VERSION", "LAST USED", "EXPIRES"]
    return table(rows, head)


def _render_issued(issued: dict[str, Any]) -> str:
    return f"{_render([issued])}\n\nToken (shown once, store it now):\n{issued['token']}"


@app.command("list")
def list_(ctx: typer.Context, code: str) -> None:
    """List the Agent tokens that may act in an Incident."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{code}/agent-tokens"), _render)


@app.command()
def issue(
    ctx: typer.Context,
    code: str,
    agent: Annotated[str, typer.Argument(help="Agent identity, e.g. agent:triage-bot")],
    days: Annotated[int, typer.Option(help="Days until it expires, at most 90")] = 30,
) -> None:
    """Issue an Agent token bound to this Incident (Analyst or Lead). It is printed once."""
    st = state(ctx)
    body = {"agent": agent, "expires_at": (datetime.now(UTC) + timedelta(days=days)).isoformat()}
    emit(st, st.api.post(f"/incidents/{code}/agent-tokens", body), _render_issued)


@app.command()
def revoke(
    ctx: typer.Context,
    code: str,
    token_id: str,
    version: Annotated[int, typer.Option(help="The token's version from `agents list`")],
) -> None:
    """Revoke an Agent token (Analyst or Lead). A stale --version is refused with the current token."""
    st = state(ctx)
    st.api.delete(f"/incidents/{code}/agent-tokens/{token_id}", params={"version": version})
    if not st.as_json:
        typer.echo(f"Revoked {token_id} for {code}")
