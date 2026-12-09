import importlib
import pkgutil
from importlib.metadata import version
from typing import Annotated

import typer

from imladris.cli import commands
from imladris.cli.output import State

app = typer.Typer(help="Imladris command-line client")


def _print_version(value: bool) -> None:
    if value:
        typer.echo(f"imladris {version('imladris')}")
        raise typer.Exit()


@app.callback()
def root(
    ctx: typer.Context,
    as_json: Annotated[bool, typer.Option("--json", help="Print API responses as JSON")] = False,
    run: Annotated[
        str | None,
        typer.Option(
            "--run",
            envvar="IMLADRIS_RUN",
            help="Agent Run to name on every request (Agents: see `run open`)",
        ),
    ] = None,
    _version: Annotated[
        bool,
        typer.Option("--version", callback=_print_version, is_eager=True, help="Print the version"),
    ] = False,
) -> None:
    if ctx.obj is None:
        ctx.obj = State()
    ctx.obj.as_json = as_json
    ctx.obj.run = run or None


def _register_command_groups() -> None:
    for module in sorted(pkgutil.iter_modules(commands.__path__), key=lambda m: m.name):
        app.add_typer(importlib.import_module(f"{commands.__name__}.{module.name}").app)


_register_command_groups()


def main() -> None:
    app()
