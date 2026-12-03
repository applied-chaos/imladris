from typing import Annotated

import typer
import uvicorn

from imladris.server.config import Settings
from imladris.server.migrate import upgrade

cli = typer.Typer(help="imladris API server", no_args_is_help=True)


@cli.command()
def migrate() -> None:
    """Apply all pending database migrations."""
    upgrade(Settings().database_url)


@cli.command()
def serve(
    host: Annotated[str, typer.Option()] = "127.0.0.1",
    port: Annotated[int, typer.Option()] = 8000,
    reload: Annotated[bool, typer.Option()] = False,
) -> None:
    """Run the API server."""
    uvicorn.run("imladris.server.app:create_app", factory=True, host=host, port=port, reload=reload)


def main() -> None:
    cli()
