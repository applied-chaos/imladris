import json
from datetime import UTC, datetime, timedelta
from pathlib import Path
from urllib.parse import parse_qsl

import httpx
import pytest
from typer.testing import CliRunner

from imladris.cli import client
from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State

CLI_CLIENT_ID = "0198a4e0-0000-7000-8000-00000000c11e"
GRANT = "urn:ietf:params:oauth:grant-type:device_code"


@pytest.fixture(autouse=True)
def config_home(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> Path:
    monkeypatch.setenv("XDG_CONFIG_HOME", str(tmp_path))
    monkeypatch.delenv("IMLADRIS_TOKEN", raising=False)
    monkeypatch.delenv("IMLADRIS_URL", raising=False)
    return tmp_path


class Server:
    """A stand-in for the imladris device grant and /api endpoints, recording each request."""

    def __init__(self) -> None:
        self.requests: list[httpx.Request] = []
        self.pending_polls = 1
        self.revoked: list[str] = []
        self.revoke_status = 204
        self.refresh_ok = True
        self.refreshes = 0

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(request)
        form = dict(parse_qsl(request.content.decode()))
        auth = request.headers.get("authorization", "")
        match request.method, request.url.path:
            case "POST", "/oauth/device/code":
                assert form["client_id"] == CLI_CLIENT_ID
                return httpx.Response(
                    200,
                    json={
                        "device_code": "dev-123",
                        "user_code": "ABCD-EFGH",
                        "verification_uri": "https://imladris.test/oauth/device",
                        "expires_in": 600,
                        "interval": 5,
                    },
                )
            case "POST", "/oauth/token" if form["grant_type"] == GRANT:
                assert form["device_code"] == "dev-123"
                if self.pending_polls > 0:
                    self.pending_polls -= 1
                    return httpx.Response(400, json={"error": "authorization_pending"})
                return httpx.Response(
                    200,
                    json={
                        "access_token": "access-1",
                        "refresh_token": "refresh-1",
                        "expires_in": 3600,
                    },
                )
            case "POST", "/oauth/token" if form["grant_type"] == "refresh_token":
                self.refreshes += 1
                if not self.refresh_ok:
                    return httpx.Response(400, json={"error": "invalid_grant"})
                assert form["refresh_token"] == "refresh-1"
                return httpx.Response(
                    200,
                    json={
                        "access_token": "access-2",
                        "refresh_token": "refresh-2",
                        "expires_in": 3600,
                    },
                )
            case "GET", "/api/v1/me":
                return httpx.Response(
                    200,
                    json={"username": "j.okafor", "display_name": "Jo Okafor", "is_admin": False},
                )
            case "DELETE", "/api/v1/token":
                if self.revoke_status == 204:
                    self.revoked.append(auth)
                return httpx.Response(self.revoke_status)
        return httpx.Response(404)

    def state(self) -> State:
        def http(url: str) -> httpx.Client:
            return httpx.Client(transport=httpx.MockTransport(self.handle), base_url=url)

        def api(url: str, token: str | None) -> CliApi:
            headers = {"Authorization": f"Bearer {token}"} if token else {}
            return CliApi(
                httpx.Client(
                    transport=httpx.MockTransport(self.handle), base_url=url, headers=headers
                )
            )

        return State(api_factory=api, http_factory=http, sleep=lambda _: None)


def invoke(server: Server, *args: str) -> tuple[int, str]:
    result = CliRunner().invoke(app, list(args), obj=server.state())
    if result.exception and not isinstance(result.exception, SystemExit):
        raise result.exception
    return result.exit_code, result.output


def stored(config_home: Path) -> dict[str, str]:
    data: dict[str, str] = json.loads((config_home / "imladris" / "credentials.json").read_text())
    return data


def test_login_shows_a_code_then_stores_short_lived_tokens(config_home: Path) -> None:
    server = Server()

    code, output = invoke(server, "login", "--url", "https://imladris.test")

    assert code == 0, output
    assert "https://imladris.test/oauth/device" in output
    assert "ABCD-EFGH" in output
    assert "Signed in as j.okafor" in output
    credentials = stored(config_home)
    assert credentials["url"] == "https://imladris.test"
    assert credentials["token"] == "access-1"
    assert credentials["refresh_token"] == "refresh-1"
    expires = datetime.fromisoformat(credentials["expires_at"])
    assert timedelta(minutes=58) < expires - datetime.now(UTC) <= timedelta(hours=1)
    assert (config_home / "imladris" / "credentials.json").stat().st_mode & 0o777 == 0o600


def test_login_stops_when_the_code_is_denied(config_home: Path) -> None:
    server = Server()
    handle = server.handle

    def deny(request: httpx.Request) -> httpx.Response:
        if request.url.path == "/oauth/token":
            return httpx.Response(400, json={"error": "access_denied"})
        return handle(request)

    server.handle = deny  # type: ignore[method-assign]

    code, output = invoke(server, "login", "--url", "https://imladris.test")

    assert code == 1
    assert "access_denied" in output
    assert not (config_home / "imladris" / "credentials.json").exists()


def signed_in(config_home: Path, *, expires_in: timedelta) -> None:
    client.save_credentials(
        "https://imladris.test",
        "access-1",
        refresh_token="refresh-1",
        expires_at=datetime.now(UTC) + expires_in,
    )


def test_an_expired_token_is_refreshed_before_use(config_home: Path) -> None:
    server = Server()
    signed_in(config_home, expires_in=timedelta(seconds=-5))

    assert client.resolve_token(server.state().http_factory) == "access-2"

    credentials = stored(config_home)
    assert credentials["token"] == "access-2"
    assert credentials["refresh_token"] == "refresh-2"


def test_a_valid_token_is_not_refreshed(config_home: Path) -> None:
    server = Server()
    signed_in(config_home, expires_in=timedelta(minutes=30))

    assert client.resolve_token(server.state().http_factory) == "access-1"
    assert server.refreshes == 0


def test_a_refused_refresh_leaves_the_stale_token_for_the_server_to_reject(
    config_home: Path,
) -> None:
    server = Server()
    server.refresh_ok = False
    signed_in(config_home, expires_in=timedelta(seconds=-5))

    assert client.resolve_token(server.state().http_factory) == "access-1"


def test_an_environment_token_is_never_refreshed(
    config_home: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    server = Server()
    signed_in(config_home, expires_in=timedelta(seconds=-5))
    monkeypatch.setenv("IMLADRIS_TOKEN", "from-env")

    assert client.resolve_token(server.state().http_factory) == "from-env"
    assert server.refreshes == 0


@pytest.mark.parametrize("status", [204, 401])
def test_logout_revokes_the_token_and_forgets_it(config_home: Path, status: int) -> None:
    server = Server()
    server.revoke_status = status
    signed_in(config_home, expires_in=timedelta(minutes=30))

    code, output = invoke(server, "logout")

    assert code == 0, output
    assert not (config_home / "imladris" / "credentials.json").exists()
    assert server.revoked == (["Bearer access-1"] if status == 204 else [])


def test_logout_keeps_the_credentials_when_the_server_cannot_revoke(config_home: Path) -> None:
    server = Server()
    server.revoke_status = 503
    signed_in(config_home, expires_in=timedelta(minutes=30))

    code, output = invoke(server, "logout")

    assert code == 1
    assert "not revoked" in output
    assert stored(config_home)["token"] == "access-1"


def test_logout_when_signed_out_says_so(config_home: Path) -> None:
    code, output = invoke(Server(), "logout")

    assert code == 0
    assert "Not signed in" in output
