import json
import time
from collections.abc import Callable, Sequence
from dataclasses import dataclass, field
from datetime import UTC, datetime
from typing import Any

import httpx
import typer

from imladris.cli.client import Api, default_api, default_http, resolve_token, resolve_url


@dataclass
class State:
    """Per-invocation CLI state, passed to commands as the Typer context object."""

    api_factory: Callable[[str, str | None], Api] = default_api
    http_factory: Callable[[str], httpx.Client] = default_http
    sleep: Callable[[float], None] = time.sleep
    lookup_factory: Callable[[], httpx.Client] = lambda: httpx.Client(
        timeout=30, follow_redirects=True
    )
    parts_factory: Callable[[], httpx.Client] = lambda: httpx.Client(
        timeout=httpx.Timeout(30, read=600)
    )
    now: Callable[[], datetime] = lambda: datetime.now(UTC)
    as_json: bool = False
    run: str | None = None
    _api: Api | None = field(default=None, init=False)

    @property
    def api(self) -> Api:
        if self._api is None:
            self._api = self.api_factory(resolve_url(), resolve_token(self.http_factory))
            self._api.run = self.run
        return self._api


def state(ctx: typer.Context) -> State:
    obj: State = ctx.obj
    return obj


def utc(value: str) -> str:
    return datetime.fromisoformat(value).strftime("%Y-%m-%d %H:%M UTC")


def table(rows: Sequence[Sequence[object]], headers: Sequence[str]) -> str:
    cells = [[str(h) for h in headers], *[[str(c) for c in r] for r in rows]]
    widths = [max(len(r[i]) for r in cells) for i in range(len(headers))]
    lines = ["  ".join(c.ljust(w) for c, w in zip(r, widths, strict=True)).rstrip() for r in cells]
    return "\n".join(lines)


def emit(st: State, data: Any, render: Callable[[Any], str]) -> None:
    typer.echo(json.dumps(data, indent=2) if st.as_json else render(data))
