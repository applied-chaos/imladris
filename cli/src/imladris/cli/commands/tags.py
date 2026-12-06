from enum import StrEnum
from typing import Annotated, Any

import typer

from imladris.cli.options import RecordVersion, incident_path, tag_body
from imladris.cli.output import emit, state, table

app = typer.Typer(
    name="tags",
    help="Tags: names that group records; applying one never changes the record",
    no_args_is_help=True,
)

SYSTEM = "/settings/tags"
IncidentOption = Annotated[str | None, typer.Option("--incident", help="Incident code")]
SystemOption = Annotated[bool, typer.Option("--system", help="System-wide Tags (Admin)")]


class Switch(StrEnum):
    ON = "on"
    OFF = "off"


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
    managed = "uses" in tags[0]
    headers = ["TAG", "COLOUR", "SCOPE"] + (["EXPORTABLE", "USES", "VERSION"] if managed else [])
    rows = [
        (t["name"], t["color"] or "-", t["scope"])
        + ((str(t["exportable"]).lower(), str(t["uses"]), str(t["version"])) if managed else ())
        for t in tags
    ]
    return table(rows, headers)


def _render_one(tag: dict[str, Any]) -> str:
    return _render_list([tag])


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
def list_(ctx: typer.Context, code: Annotated[str | None, typer.Argument()] = None) -> None:
    """List the Tags of an Incident, or the system-wide Tags (Admin) without a code."""
    st = state(ctx)
    path = incident_path(code, "tags") if code else SYSTEM
    emit(st, st.api.get(path), _render_list)


def _scope(incident: str | None, system: bool) -> str:
    if (incident is None) == (not system):
        raise typer.BadParameter("give exactly one of --incident CODE or --system")
    return incident_path(incident, "tags") if incident else SYSTEM


@app.command()
def create(
    ctx: typer.Context,
    name: str,
    incident: IncidentOption = None,
    system: SystemOption = False,
    colour: Annotated[str | None, typer.Option("--colour", help="red, orange, ... pink")] = None,
    exportable: Annotated[bool, typer.Option(help="System Tags: export as STIX labels")] = False,
) -> None:
    """Create a Tag in an Incident or system-wide (Admin)."""
    path = _scope(incident, system)
    body: dict[str, Any] = {"name": name}
    if colour:
        body["color"] = colour
    if exportable:
        body["exportable"] = True
    st = state(ctx)
    emit(st, st.api.post(path, body), _render_one)


def _change(
    ctx: typer.Context, incident: str | None, system: bool, name: str, body: dict[str, Any]
) -> None:
    path = _scope(incident, system)
    st = state(ctx)
    emit(st, st.api.patch(f"{path}/{name}", body), _render_one)


@app.command()
def rename(
    ctx: typer.Context,
    name: str,
    new_name: str,
    version: RecordVersion,
    incident: IncidentOption = None,
    system: SystemOption = False,
) -> None:
    """Rename a Tag; every record that carries it follows."""
    _change(ctx, incident, system, name, {"version": version, "name": new_name})


@app.command()
def recolour(
    ctx: typer.Context,
    name: str,
    colour: Annotated[str, typer.Argument(help="a colour name, or none to clear")],
    version: RecordVersion,
    incident: IncidentOption = None,
    system: SystemOption = False,
) -> None:
    """Change a Tag's colour."""
    value = None if colour == "none" else colour
    _change(ctx, incident, system, name, {"version": version, "color": value})


@app.command()
def exportable(
    ctx: typer.Context,
    name: str,
    setting: Annotated[Switch, typer.Argument(help="on or off")],
    version: RecordVersion,
    system: SystemOption = False,
) -> None:
    """Set whether a system Tag is exported as a STIX label (Admin; needs --system)."""
    _change(ctx, None, system, name, {"version": version, "exportable": setting is Switch.ON})


@app.command()
def delete(
    ctx: typer.Context,
    name: str,
    version: RecordVersion,
    incident: Annotated[str, typer.Option("--incident", help="Incident code")],
    yes: Annotated[bool, typer.Option("--yes", help="Skip the confirmation")] = False,
) -> None:
    """Delete an Incident Tag and remove it from every record that carries it."""
    st = state(ctx)
    path = f"{incident_path(incident, 'tags')}/{name}"
    uses = st.api.get(path)["uses"]
    question = f"Tag {name} is on {uses} record(s); deleting removes it from all of them."
    if not yes:
        try:
            go = typer.confirm(f"{question} Continue?")
        except typer.Abort:
            go = False
        if not go:
            typer.echo(f"{question} Aborted; pass --yes to confirm.", err=True)
            raise typer.Exit(1)
    done = st.api.delete(path, params={"version": version})
    emit(st, done, lambda d: f"Deleted {name}; removed from {d['uses_removed']} record(s)")
