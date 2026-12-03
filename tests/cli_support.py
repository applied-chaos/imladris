from support import Api
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State


class Cli:
    def __init__(self, api: Api) -> None:
        self.api = api
        self.runner = CliRunner()

    def __call__(self, user: str, *args: str, admin: bool = False) -> str:
        client = self.api.as_(user, admin=admin)
        result = self.runner.invoke(
            app, list(args), obj=State(api_factory=lambda *_: CliApi(client))
        )
        assert result.exit_code == 0, result.output
        return result.output

    def fails(self, user: str, *args: str, admin: bool = False) -> str:
        client = self.api.as_(user, admin=admin)
        result = self.runner.invoke(
            app, list(args), obj=State(api_factory=lambda *_: CliApi(client))
        )
        assert result.exit_code == 1
        return result.output

    def fails_usage(self, user: str, *args: str) -> str:
        client = self.api.as_(user)
        result = self.runner.invoke(
            app, list(args), obj=State(api_factory=lambda *_: CliApi(client))
        )
        assert result.exit_code == 2
        return result.output
