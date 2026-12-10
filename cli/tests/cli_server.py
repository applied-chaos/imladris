"""A scripted API for CLI contract tests: replies are served in order, requests are recorded."""

import json
from collections.abc import Callable
from typing import Any, ClassVar

import httpx
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State

Reply = tuple[int, Any]


class Server:
    prefix: ClassVar[tuple[str, ...]] = ()

    def __init__(
        self, *replies: Reply, parts: Callable[[httpx.Request], httpx.Response] | None = None
    ) -> None:
        self.replies = list(replies)
        self.requests: list[httpx.Request] = []
        self.parts = parts
        self.part_requests: list[httpx.Request] = []

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(request)
        status, body = self.replies.pop(0)
        if isinstance(body, bytes):
            return httpx.Response(status, content=body)
        return httpx.Response(status, json=body)

    def run(self, *args: str) -> tuple[int, str]:
        client = httpx.Client(transport=httpx.MockTransport(self.handle), base_url="http://t")
        state = State(api_factory=lambda *_: CliApi(client))
        if self.parts is not None:
            handler = self.parts

            def record(request: httpx.Request) -> httpx.Response:
                self.part_requests.append(request)
                return handler(request)

            state.parts_factory = lambda: httpx.Client(transport=httpx.MockTransport(record))
        result = CliRunner().invoke(app, [*self.prefix, *args], obj=state)
        return result.exit_code, result.output + (
            repr(result.exception) if result.exception else ""
        )

    def ok(self, *args: str) -> str:
        code, out = self.run(*args)
        assert code == 0, out
        return out

    def sent(self, index: int = 0) -> dict[str, Any]:
        body: dict[str, Any] = json.loads(self.requests[index].content)
        assert body.pop("schema_version") == 1, "every write states schema_version"
        return body

    def params(self, index: int = 0) -> dict[str, str]:
        params = dict(self.requests[index].url.params)
        if self.requests[index].method != "GET":
            assert params.pop("schema_version") == "1", "every write states schema_version"
        return params
