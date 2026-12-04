import json
from pathlib import Path

import httpx
import pytest
from support import Api
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.commands import auth
from imladris.cli.main import app
from imladris.cli.output import State


@pytest.fixture(autouse=True)
def config_home(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> Path:
    monkeypatch.setenv("XDG_CONFIG_HOME", str(tmp_path))
    monkeypatch.delenv("IMLADRIS_TOKEN", raising=False)
    monkeypatch.delenv("IMLADRIS_URL", raising=False)
    return tmp_path


def test_login_with_a_token_stores_it_privately(api: Api, config_home: Path) -> None:
    token = api.idp.token("j.okafor")
    api.client.headers.pop("Authorization", None)

    def factory(_url: str, token: str | None) -> CliApi:
        api.client.headers["Authorization"] = f"Bearer {token}"
        return CliApi(api.client)

    state = State(api_factory=factory)

    result = CliRunner().invoke(
        app, ["auth", "login", "--url", "http://testserver", "--token", token], obj=state
    )

    assert result.exit_code == 0, result.output
    assert "Signed in as j.okafor" in result.output
    stored = config_home / "imladris" / "credentials.json"
    assert json.loads(stored.read_text()) == {"url": "http://testserver", "token": token}
    assert stored.stat().st_mode & 0o777 == 0o600


def test_device_flow_obtains_a_token_from_the_oidc_provider() -> None:
    calls: list[str] = []

    def idp(request: httpx.Request) -> httpx.Response:
        calls.append(request.url.path)
        match request.url.path:
            case "/.well-known/openid-configuration":
                return httpx.Response(
                    200,
                    json={
                        "device_authorization_endpoint": "https://idp.test/device",
                        "token_endpoint": "https://idp.test/token",
                    },
                )
            case "/device":
                assert b"client_id=imladris-web" in request.content
                return httpx.Response(
                    200,
                    json={
                        "device_code": "dev-123",
                        "user_code": "ABCD-EFGH",
                        "verification_uri_complete": "https://idp.test/activate?code=ABCD-EFGH",
                        "interval": 0,
                    },
                )
            case "/token" if calls.count("/token") == 1:
                return httpx.Response(400, json={"error": "authorization_pending"})
            case "/token":
                return httpx.Response(200, json={"access_token": "the-token"})
        return httpx.Response(404)

    prompts: list[str] = []
    token = auth.device_flow(
        httpx.Client(transport=httpx.MockTransport(idp)),
        issuer="https://idp.test",
        client_id="imladris-web",
        audience="imladris",
        show=prompts.append,
        sleep=lambda _: None,
    )

    assert token == "the-token"
    assert any("https://idp.test/activate?code=ABCD-EFGH" in p for p in prompts)
