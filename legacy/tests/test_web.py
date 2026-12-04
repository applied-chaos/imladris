from collections.abc import Iterator
from pathlib import Path

import pytest
from fastapi.testclient import TestClient
from support import Api

from imladris.server.app import create_app
from imladris.server.config import Settings

INDEX = "<!doctype html><title>spa</title>"


@pytest.fixture
def web_client(settings: Settings, tmp_path: Path) -> Iterator[TestClient]:
    web = tmp_path / "web"
    (web / "static").mkdir(parents=True)
    (web / "assets").mkdir()
    (web / "index.html").write_text(INDEX)
    (web / "static" / "imladris.css").write_text("body{}")
    (web / "assets" / "app.js").write_text("export {}")
    (tmp_path / "secret.txt").write_text("secret")
    with TestClient(create_app(settings.model_copy(update={"web_dir": web}))) as client:
        yield client


def test_serves_spa_beside_api(web_client: TestClient) -> None:
    assert web_client.get("/").text == INDEX
    assert web_client.get("/incidents/INC-0001/events").text == INDEX
    assert web_client.get("/static/imladris.css").text == "body{}"
    assert web_client.get("/assets/app.js").text == "export {}"
    assert web_client.get("/api/config").json()["oidc_client_id"] == "imladris-web"


def test_api_and_asset_misses_are_not_the_spa(web_client: TestClient) -> None:
    assert web_client.get("/api/nope").status_code == 404
    assert web_client.get("/static/nope.css").status_code == 404
    assert web_client.get("/assets/nope.js").status_code == 404


def test_cannot_escape_web_dir(web_client: TestClient) -> None:
    assert web_client.get("/%2e%2e/secret.txt").text == INDEX


def test_no_web_dir_serves_api_only(api: Api) -> None:
    assert api.client.get("/").status_code == 404


def test_healthz_is_not_swallowed_by_the_spa(web_client: TestClient) -> None:
    assert web_client.get("/healthz").json() == {"status": "ok"}
