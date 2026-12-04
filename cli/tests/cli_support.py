from typing import Any

import httpx
from support import Api
from typer.testing import CliRunner, Result

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State


class _Inline:
    """Answers the upload policy the legacy test server lacks: everything goes inline."""

    def __init__(self, client: Any) -> None:
        self.client = client

    def request(self, method: str, url: str, **kwargs: Any) -> Any:
        if url == "/api/evidence/upload-policy":
            return httpx.Response(200, json={"path": "inline", "threshold_bytes": 2**40})
        return self.client.request(method, url, **kwargs)


class Cli:
    def __init__(self, api: Api) -> None:
        self.api = api
        self.runner = CliRunner()

    def _run(self, user: str, args: tuple[str, ...], admin: bool = False) -> Result:
        client = _Inline(self.api.as_(user, admin=admin))
        return self.runner.invoke(app, list(args), obj=State(api_factory=lambda *_: CliApi(client)))

    def __call__(self, user: str, *args: str, admin: bool = False) -> str:
        result = self._run(user, args, admin)
        assert result.exit_code == 0, result.output
        return result.output

    def fails(self, user: str, *args: str, admin: bool = False) -> str:
        result = self._run(user, args, admin)
        assert result.exit_code == 1
        return result.output

    def fails_usage(self, user: str, *args: str) -> str:
        result = self._run(user, args)
        assert result.exit_code == 2
        return result.output
