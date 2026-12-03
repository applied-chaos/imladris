from typing import Annotated, Any

import typer

from imladris.cli.client import fail

LABELS = {"none": 0, "low": 15, "med": 50, "high": 85}

Confidence = Annotated[
    str | None, typer.Option(help="none, low, med, high or a STIX number from 0 to 100")
]
Stance = Annotated[str, typer.Option(help="supports or refutes")]
Locator = Annotated[str, typer.Option(help="Line range, offset or record id")]
Excerpt = Annotated[str, typer.Option(help="Quoted text from the Evidence")]


def confidence_value(value: str | None) -> int | None:
    if value is None:
        return None
    if value in LABELS:
        return LABELS[value]
    if value.isdigit() and int(value) <= 100:
        return int(value)
    fail("--confidence is none, low, med, high or a number from 0 to 100")


def citations(items: list[str] | None, stance: str = "supports") -> list[dict[str, Any]]:
    """Parse repeated EV or EV:locator options into Citation bodies."""
    out: list[dict[str, Any]] = []
    for item in items or []:
        evidence, _, locator = item.partition(":")
        out.append({"evidence": evidence, "stance": stance, "locator": locator})
    return out
