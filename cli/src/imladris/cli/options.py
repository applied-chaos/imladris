from enum import StrEnum
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import State, emit

LABELS = {"none": 0, "low": 15, "med": 50, "high": 85}


class Stance(StrEnum):
    SUPPORTS = "supports"
    REFUTES = "refutes"


def parse_confidence(value: str) -> int:
    if value in LABELS:
        return LABELS[value]
    if value.isdigit() and int(value) <= 100:
        return int(value)
    raise typer.BadParameter("none, low, med, high or a number from 0 to 100")


Confidence = Annotated[
    int | None,
    typer.Option(
        parser=parse_confidence, metavar="TEXT", help="none, low, med, high or a STIX number 0-100"
    ),
]
StanceOption = Annotated[Stance, typer.Option(help="supports or refutes")]
Locator = Annotated[str, typer.Option(help="Line range, offset or record id")]
Excerpt = Annotated[str, typer.Option(help="Quoted text from the cited record")]
RecordVersion = Annotated[
    int, typer.Option("--version", help="Version you read (see `show` or `list`)")
]
CitationVersion = Annotated[int, typer.Option("--version", help="Citation version (see `show`)")]


def text_arg(value: str) -> str:
    """`@file` reads long or multi-line text from a file."""
    return Path(value[1:]).read_text(encoding="utf-8") if value.startswith("@") else value


def incident_path(code: str, segment: str) -> str:
    return f"/incidents/{code}/{segment}"


def citations(items: list[str] | None, stance: Stance = Stance.SUPPORTS) -> list[dict[str, Any]]:
    """Parse repeated EV or EV:locator options into Citation bodies."""
    out: list[dict[str, Any]] = []
    for item in items or []:
        evidence, _, locator = item.partition(":")
        out.append({"evidence": evidence, "stance": stance.value, "locator": locator})
    return out


def citation_body(
    cited_field: str, target: str, stance: Stance, locator: str, excerpt: str
) -> dict[str, str]:
    return {cited_field: target, "stance": stance.value, "locator": locator, "excerpt": excerpt}


def cite_record(
    st: State,
    path: str,
    owner: str,
    key: str,
    target: str,
    stance: Stance,
    locator: str,
    excerpt: str,
) -> None:
    made = st.api.post(path, citation_body(key, target, stance, locator, excerpt))
    emit(st, made, lambda c: f"{owner} now cites {c[key]} ({c['stance']})")


def remove_record(st: State, path: str, code: str, version: int | None = None) -> None:
    st.api.delete(path, **({"params": {"version": version}} if version is not None else {}))
    emit(st, {"deleted": code}, lambda _: f"Removed {code}")


def withdraw_citation(st: State, path: str, citation_id: str, version: int | None = None) -> None:
    st.api.delete(path, **({"params": {"version": version}} if version is not None else {}))
    emit(st, {"withdrawn": citation_id}, lambda _: f"Withdrew Citation {citation_id}")


TagNames = Annotated[
    list[str] | None, typer.Option("--tag", help="Tag to apply after saving; repeatable")
]
TagColour = Annotated[
    str | None,
    typer.Option(
        "--tag-colour",
        help="Colour for tags this command creates: red, orange, amber, green, teal, blue, "
        "purple, pink",
    ),
]


def tag_body(name: str, colour: str | None) -> dict[str, str]:
    return {"name": name, **({"color": colour} if colour else {})}


def tags_text(record: dict[str, Any]) -> str:
    """The record's tag names for a show line; empty when it has none."""
    return ", ".join(t["name"] for t in record.get("tags") or [])


def apply_tags(st: State, path: str, names: list[str] | None, colour: str | None) -> None:
    """POST each tag to `path`/tags; applying is idempotent, so a rerun converges."""
    for name in names or []:
        st.api.post(f"{path}/tags", tag_body(name, colour))


CategoryName = Annotated[
    str | None, typer.Option("--category", help="Category name; list them with `categories list`")
]
NoCategory = Annotated[bool, typer.Option("--no-category", help="Clear the Category")]


def category_change(category: str | None, no_category: bool) -> dict[str, str | None]:
    """The `category` body field for an edit: a name sets it, --no-category sends null."""
    if category is not None and no_category:
        fail("Give --category or --no-category, not both")
    if no_category:
        return {"category": None}
    return {} if category is None else {"category": category}
