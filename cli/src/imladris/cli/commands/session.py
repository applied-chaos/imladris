from typing import Annotated

import httpx
import typer

from imladris.cli.client import (
    clear_credentials,
    fail,
    resolve_url,
    save_credentials,
    stored_credentials,
)
from imladris.cli.oauth import OAuthError, await_tokens, request_device_code
from imladris.cli.output import state

app = typer.Typer()


@app.command()
def login(
    ctx: typer.Context,
    url: Annotated[str | None, typer.Option(help="Imladris server URL")] = None,
) -> None:
    """Sign in: show a code that a signed-in person approves in their browser."""
    st = state(ctx)
    url = url or resolve_url()
    try:
        with st.http_factory(url) as http:
            device = request_device_code(http)
            typer.echo(f"Open {device.verification_uri} and enter the code {device.user_code}")
            tokens = await_tokens(http, device, st.sleep)
    except OAuthError as e:
        fail(str(e))
    me = st.api_factory(url, tokens.access_token).get("/me")
    save_credentials(
        url,
        tokens.access_token,
        refresh_token=tokens.refresh_token,
        expires_at=tokens.expires_at,
    )
    typer.echo(f"Signed in as {me['username']}")


@app.command()
def logout(ctx: typer.Context) -> None:
    """Revoke this device's tokens on the server and forget them."""
    st = state(ctx)
    stored = stored_credentials()
    if "token" not in stored:
        typer.echo("Not signed in")
        return
    try:
        with st.http_factory(stored["url"]) as http:
            status = http.delete(
                "/api/v1/token", headers={"Authorization": f"Bearer {stored['token']}"}
            ).status_code
    except httpx.TransportError as e:
        fail(f"Tokens not revoked, the server could not be reached: {e}")
    if status not in (204, 401):
        fail(f"Tokens not revoked: the server answered {status}. Your credentials were kept.")
    clear_credentials()
    typer.echo("Signed out")
