import json
import os
from collections.abc import Callable
from dataclasses import dataclass, field
from datetime import UTC, datetime, timedelta
from pathlib import Path
from typing import IO, Any, NoReturn, Protocol

import httpx
import typer

from imladris.cli.oauth import refresh_tokens

DEFAULT_URL = "http://127.0.0.1:8000"


def credentials_path() -> Path:
    base = os.environ.get("XDG_CONFIG_HOME") or str(Path.home() / ".config")
    return Path(base) / "imladris" / "credentials.json"


def save_credentials(
    url: str, token: str, *, refresh_token: str | None = None, expires_at: datetime | None = None
) -> None:
    path = credentials_path()
    path.parent.mkdir(parents=True, exist_ok=True)
    data = {"url": url, "token": token}
    if refresh_token is not None:
        data["refresh_token"] = refresh_token
    if expires_at is not None:
        data["expires_at"] = expires_at.isoformat()
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
    with os.fdopen(fd, "w") as f:
        json.dump(data, f)


def clear_credentials() -> None:
    credentials_path().unlink(missing_ok=True)


def stored_credentials() -> dict[str, str]:
    try:
        data: dict[str, str] = json.loads(credentials_path().read_text())
    except FileNotFoundError:
        return {}
    return data


def resolve_url() -> str:
    return os.environ.get("IMLADRIS_URL") or stored_credentials().get("url") or DEFAULT_URL


REFRESH_MARGIN = timedelta(seconds=60)


def resolve_token(http_factory: Callable[[str], httpx.Client] | None = None) -> str | None:
    """The token to send. A stored token that is about to expire is refreshed first."""
    if env := os.environ.get("IMLADRIS_TOKEN"):
        return env
    stored = stored_credentials()
    token = stored.get("token")
    refresh, expires = stored.get("refresh_token"), stored.get("expires_at")
    if token is None or refresh is None or expires is None:
        return token
    if datetime.now(UTC) < datetime.fromisoformat(expires) - REFRESH_MARGIN:
        return token
    url = stored["url"]
    with (http_factory or default_http)(url) as http:
        fresh = refresh_tokens(http, refresh)
    if fresh is None:
        return token
    save_credentials(
        url,
        fresh.access_token,
        refresh_token=fresh.refresh_token or refresh,
        expires_at=fresh.expires_at,
    )
    return fresh.access_token


def fail(message: str) -> NoReturn:
    typer.secho(message, fg=typer.colors.RED, err=True)
    raise typer.Exit(1)


class Response(Protocol):
    @property
    def status_code(self) -> int: ...
    @property
    def is_error(self) -> bool: ...
    @property
    def text(self) -> str: ...
    @property
    def content(self) -> bytes: ...
    def json(self) -> Any: ...


class HttpClient(Protocol):
    def request(
        self,
        method: str,
        url: str,
        *,
        json: Any = ...,
        params: Any = ...,
        data: Any = ...,
        files: Any = ...,
        content: Any = ...,
        headers: Any = ...,
    ) -> Response: ...


def _error_detail(response: Response) -> str:
    """The server's message; a stale save (409) also carries the record as stored now."""
    try:
        body = response.json()
    except ValueError:
        return response.text
    if not isinstance(body, dict):
        return response.text
    detail = body.get("detail") or body.get("message") or response.text
    if not isinstance(detail, str):
        detail = "; ".join(str(d.get("msg", d)) if isinstance(d, dict) else str(d) for d in detail)
    errors = body.get("errors")
    if isinstance(errors, dict):
        detail = "; ".join([detail, *(str(m) for messages in errors.values() for m in messages)])
    if "current" in body:
        detail += "\nCurrent record:\n" + json.dumps(body["current"], indent=2)
    return detail


def _storage_client() -> httpx.Client:
    return httpx.Client(timeout=600)


@dataclass
class Api:
    http: HttpClient
    storage: httpx.Client = field(default_factory=_storage_client)

    def request(self, method: str, path: str, *, raw: bool = False, **kwargs: Any) -> Any:
        response = self.http.request(method, f"/api{path}", **kwargs)
        if response.status_code == 401:
            fail("Not signed in, or your token has expired. Run `imladris login`.")
        if response.is_error:
            fail(f"{response.status_code}: {_error_detail(response)}")
        if raw:
            return response.content
        return response.json() if response.content else None

    def get(self, path: str, **kwargs: Any) -> Any:
        return self.request("GET", path, **kwargs)

    def post(self, path: str, body: object) -> Any:
        return self.request("POST", path, json=body)

    def upload(
        self, path: str, fields: dict[str, str | list[str]], filename: str, content: IO[bytes]
    ) -> Any:
        form = {f"{k}[]" if isinstance(v, list) else k: v for k, v in fields.items()}
        return self.request("POST", path, data=form, files={"file": (filename, content)})

    def put_part(self, url: str, content: bytes) -> str:
        """PUT one part to a presigned storage URL (no imladris credentials) and return its ETag."""
        response = self.storage.put(url, content=content)
        if response.is_error:
            fail(f"Storage refused a part: {response.status_code}")
        etag: str | None = response.headers.get("ETag")
        if etag is None:
            fail("Storage did not return an ETag for a part")
        return etag

    def send_bytes(self, path: str, content: bytes, content_type: str) -> Any:
        return self.request("POST", path, content=content, headers={"content-type": content_type})

    def download(self, path: str) -> bytes:
        content: bytes = self.request("GET", path, raw=True)
        return content

    def put(self, path: str, body: object) -> Any:
        return self.request("PUT", path, json=body)

    def patch(self, path: str, body: object) -> Any:
        return self.request("PATCH", path, json=body)

    def delete(self, path: str, **kwargs: Any) -> Any:
        return self.request("DELETE", path, **kwargs)


def default_api(url: str, token: str | None) -> Api:
    headers = {"Authorization": f"Bearer {token}"} if token else {}
    return Api(httpx.Client(base_url=url, headers=headers, timeout=30))


def default_http(url: str) -> httpx.Client:
    return httpx.Client(base_url=url, timeout=30)
