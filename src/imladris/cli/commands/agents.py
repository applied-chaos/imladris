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
            ",".join(t["scopes"]),
            utc(t["last_used_at"]) if t["last_used_at"] else "never",
            utc(t["expires_at"]) + (" (expired)" if t["expired"] else ""),
            ",".join(t["incidents"]),
        )
        for t in tokens
    ]
    head = ["ID", "AGENT", "ISSUED BY", "SCOPES", "LAST USED", "EXPIRES", "INCIDENTS"]
    return table(rows, head)


def _render_issued(token: dict[str, Any]) -> str:
    return f"{_render([token])}\n\nToken (shown once, store it now):\n{token['token']}"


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
    scope: Annotated[
        list[str] | None, typer.Option(help="read (always), propose or import; repeatable")
    ] = None,
    incident: Annotated[
        list[str] | None, typer.Option(help="A further Incident the token may act in")
    ] = None,
) -> None:
    """Issue an Agent token (Lead only). It is printed once and cannot be read again."""
    st = state(ctx)
    body: dict[str, Any] = {
        "agent": agent,
        "expires_at": (datetime.now(UTC) + timedelta(days=days)).isoformat(),
        "incidents": incident or [],
    }
    if scope:
        body["scopes"] = scope
    emit(st, st.api.post(f"/incidents/{code}/agent-tokens", body), _render_issued)


@app.command()
def revoke(ctx: typer.Context, code: str, token_id: str) -> None:
    """Revoke an Agent token for an Incident (Lead only)."""
    st = state(ctx)
    st.api.delete(f"/incidents/{code}/agent-tokens/{token_id}")
    if not st.as_json:
        typer.echo(f"Revoked {token_id} for {code}")
