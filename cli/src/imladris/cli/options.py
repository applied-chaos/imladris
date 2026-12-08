from typing import Annotated

import typer

RecordVersion = Annotated[int, typer.Option("--version", help="Version you read (see `list`)")]
