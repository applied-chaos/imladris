from typing import Annotated, Any

import typer

from imladris.cli.options import incident_path, tag_body
from imladris.cli.output import emit, state, table

app = typer.Typer(
    name="tags",
    help="Tags: names that group records; applying one never changes the record",
    no_args_is_help=True,
)

Colour = Annotated[
    str | None,
    typer.Option(
        "--colour",
        help="red, orange, amber, green, teal, blue, purple or pink; used only if the tag is new",
    ),
]


SEGMENTS = {
    "EVT": "events",
    "FD": "findings",
    "IN": "indicators",
    "CA": "actions",
    "RL": "relationships",
    "VD": "verdicts",
    "LK": "reference-links",
    "EV": "evidence",
    "CS": "clock-skews",
}


def _target(code: str, record: str) -> str:
    segment = SEGMENTS.get(record.split("-", 1)[0].upper(), "observations")
    return f"{incident_path(code, segment)}/{record}/tags"


def _render_list(tags: list[dict[str, Any]]) -> str:
    if not tags:
        return "No tags"
    return table(
        [(t["name"], t["color"] or "-", t["scope"]) for t in tags], ["TAG", "COLOUR", "SCOPE"]
    )


def _render_names(tags: list[dict[str, Any]]) -> str:
    return "Tags " + (", ".join(t["name"] for t in tags) or "none")


@app.command()
def apply(ctx: typer.Context, code: str, record: str, name: str, colour: Colour = None) -> None:
    """Tag any record by its code (EVT-, FD-, IN-, CA-, RL-, VD-, LK-, EV-, CS-, Observations).

    Repeating it changes nothing."""
    st = state(ctx)
    emit(st, st.api.post(_target(code, record), tag_body(name, colour)), _render_names)


@app.command()
def remove(ctx: typer.Context, code: str, record: str, name: str) -> None:
    """Remove a tag from a record."""
    st = state(ctx)
    emit(st, st.api.delete(f"{_target(code, record)}/{name}"), _render_names)


@app.command("list")
def list_(ctx: typer.Context, code: str) -> None:
    """List the Tags available in an Incident."""
    st = state(ctx)
    emit(st, st.api.get(incident_path(code, "tags")), _render_list)
