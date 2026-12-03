import importlib
import pkgutil
from typing import Annotated

import typer

from imladris.cli import commands
from imladris.cli.output import State

app = typer.Typer(help="imladris command-line client for the Incident Case Record API")


@app.callback()
def root(
    ctx: typer.Context,
    as_json: Annotated[bool, typer.Option("--json", help="Print API responses as JSON")] = False,
) -> None:
    if ctx.obj is None:
        ctx.obj = State()
    ctx.obj.as_json = as_json


def _register_command_groups() -> None:
    for module in sorted(pkgutil.iter_modules(commands.__path__), key=lambda m: m.name):
        app.add_typer(importlib.import_module(f"{commands.__name__}.{module.name}").app)


_register_command_groups()


def main() -> None:
    app()
