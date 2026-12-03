import time
from collections.abc import Callable
from typing import Annotated, Any

import httpx
import typer

from imladris.cli.client import Api, fail, resolve_url, save_credentials
from imladris.cli.output import emit, state

app = typer.Typer(name="auth", help="Sign in to an imladris server", no_args_is_help=True)


def device_flow(
    http: httpx.Client,
    *,
    issuer: str,
    client_id: str,
    audience: str,
    show: Callable[[str], None],
    sleep: Callable[[float], None] = time.sleep,
) -> str:
    """OAuth 2.0 device authorisation grant (RFC 8628) against the OIDC provider."""
    discovery = http.get(issuer.rstrip("/") + "/.well-known/openid-configuration").json()
    if "device_authorization_endpoint" not in discovery:
        fail("The OIDC provider does not support device sign-in; use --token instead.")
    start = http.post(
        discovery["device_authorization_endpoint"],
        data={"client_id": client_id, "scope": "openid profile", "audience": audience},
    ).json()
    url = start.get("verification_uri_complete") or start["verification_uri"]
    show(f"Open {url} and confirm the code {start['user_code']}")
    interval = float(start.get("interval", 5))
    while True:
        sleep(interval)
        response = http.post(
            discovery["token_endpoint"],
            data={
                "grant_type": "urn:ietf:params:oauth:grant-type:device_code",
                "device_code": start["device_code"],
                "client_id": client_id,
            },
        )
        body: dict[str, Any] = response.json()
        if response.is_success:
            token: str = body["access_token"]
            return token
        match body.get("error"):
            case "authorization_pending":
                continue
            case "slow_down":
                interval += 5
            case error:
                fail(f"Sign-in failed: {error}")


@app.command()
def login(
    ctx: typer.Context,
    url: Annotated[str | None, typer.Option(help="imladris server URL")] = None,
    token: Annotated[
        str | None, typer.Option(help="Use this OIDC access token instead of signing in")
    ] = None,
) -> None:
    """Sign in through your OIDC provider and remember the token for this server."""
    st = state(ctx)
    url = url or resolve_url()
    if token is None:
        with httpx.Client(base_url=url, timeout=30) as http:
            config = Api(http).get("/config")
        with httpx.Client(timeout=30) as http:
            token = device_flow(
                http,
                issuer=config["oidc_issuer"],
                client_id=config["oidc_client_id"],
                audience=config["oidc_audience"],
                show=typer.echo,
            )
    me = st.api_factory(url, token).get("/me")
    save_credentials(url, token)
    typer.echo(f"Signed in as {me['username']}")


@app.command()
def whoami(ctx: typer.Context) -> None:
    """Show who you are signed in as."""
    st = state(ctx)
    me = st.api.get("/me")
    emit(
        st,
        me,
        lambda m: f"{m['username']} ({m['display_name']})" + (" Admin" if m["is_admin"] else ""),
    )
