import json
import os
from dataclasses import dataclass
from pathlib import Path
from typing import IO, Any, NoReturn, Protocol

import httpx
import typer

DEFAULT_URL = "http://127.0.0.1:8000"


def credentials_path() -> Path:
    base = os.environ.get("XDG_CONFIG_HOME") or str(Path.home() / ".config")
    return Path(base) / "imladris" / "credentials.json"


def save_credentials(url: str, token: str) -> None:
    path = credentials_path()
    path.parent.mkdir(parents=True, exist_ok=True)
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
    with os.fdopen(fd, "w") as f:
        json.dump({"url": url, "token": token}, f)


def _stored() -> dict[str, str]:
    try:
        data: dict[str, str] = json.loads(credentials_path().read_text())
    except FileNotFoundError:
        return {}
    return data


def resolve_url() -> str:
    return os.environ.get("IMLADRIS_URL") or _stored().get("url") or DEFAULT_URL


def resolve_token() -> str | None:
    return os.environ.get("IMLADRIS_TOKEN") or _stored().get("token")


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


@dataclass
class Api:
    http: HttpClient

    def request(self, method: str, path: str, *, raw: bool = False, **kwargs: Any) -> Any:
        response = self.http.request(method, f"/api{path}", **kwargs)
        if response.status_code == 401:
            fail("Not signed in, or your token has expired. Run `imladris auth login`.")
        if response.is_error:
            try:
                detail = response.json().get("detail", response.text)
            except ValueError:
                detail = response.text
            if not isinstance(detail, str):
                detail = "; ".join(
                    str(d.get("msg", d)) if isinstance(d, dict) else str(d) for d in detail
                )
            fail(f"{response.status_code}: {detail}")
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
        return self.request("POST", path, data=fields, files={"file": (filename, content)})

    def send_bytes(self, path: str, content: bytes, content_type: str) -> Any:
        return self.request("POST", path, content=content, headers={"content-type": content_type})

    def download(self, path: str) -> bytes:
        content: bytes = self.request("GET", path, raw=True)
        return content

    def put(self, path: str, body: object) -> Any:
        return self.request("PUT", path, json=body)

    def patch(self, path: str, body: object) -> Any:
        return self.request("PATCH", path, json=body)

    def delete(self, path: str) -> Any:
        return self.request("DELETE", path)


def default_api(url: str, token: str | None) -> Api:
    headers = {"Authorization": f"Bearer {token}"} if token else {}
    return Api(httpx.Client(base_url=url, headers=headers, timeout=30))
