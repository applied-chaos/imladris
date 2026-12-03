from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="events",
    help="Events: what happened and when, with honest time precision, citing Evidence",
    no_args_is_help=True,
)

Time = Annotated[
    str, typer.Argument(help="When it happened, with a timezone, e.g. 2026-11-28T02:25:48Z")
]
Link = Annotated[
    list[str] | None, typer.Option("--observation", help="Observation code; repeatable")
]
Actors = Annotated[
    list[str] | None, typer.Option("--threat-actor", help="Threat Actor code; repeatable")
]
Patterns = Annotated[
    list[str] | None, typer.Option("--attack-pattern", help="Attack Pattern; repeatable")
]


def _base(code: str) -> str:
    return f"/incidents/{code}/events"


def _when(e: dict[str, Any]) -> str:
    start = utc(e["time"])
    return f"{start} to {utc(e['end_time'])}" if e["end_time"] else start


def _render_one(e: dict[str, Any]) -> str:
    lines = [
        f"{e['code']}  {e['kind']}  {e['review_state']}",
        e["description"],
        f"Time         {_when(e)} ({e['precision']})",
    ]
    if e["skew"]:
        lines.append(
            f"Clock Skew   {e['skew']['label']} on {e['skew']['host']['code']}, "
            f"recorded as {utc(e['recorded_time'])}"
        )
    if e["original_timestamp"]:
        lines.append(f"Original     {e['original_timestamp']} ({e['source_zone']})")
    if e["observations"]:
        lines.append(
            "Observations " + ", ".join(f"{o['code']} {o['name']}" for o in e["observations"])
        )
    for label, key in (("Threat Actors", "threat_actors"), ("Attack Patterns", "attack_patterns")):
        if e[key]:
            lines.append(f"{label:<12} " + ", ".join(e[key]))
    lines.append(f"Recorded     {utc(e['recorded_at'])} by {e['author']}")
    if e["uncited"]:
        lines.append("No Evidence cited")
    rows = [
        (c["evidence"], c["stance"], c["locator"] or "-", c["excerpt"] or "-")
        for c in e.get("citations", [])
    ]
    if rows:
        lines += ["", table(rows, ["EVIDENCE", "STANCE", "LOCATOR", "EXCERPT"])]
    return "\n".join(lines)


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    time: Time,
    description: str,
    end: Annotated[
        str | None, typer.Option("--end", help="End of a range, with a timezone")
    ] = None,
    precision: Annotated[str, typer.Option(help="second, minute, hour or day")] = "second",
    kind: Annotated[
        str, typer.Option(help="authentication, execution, network, file or other")
    ] = "other",
    original: Annotated[str, typer.Option(help="Timestamp as it appears in the source")] = "",
    zone: Annotated[str, typer.Option(help="Source zone: UTC, +02:00 or an IANA name")] = "UTC",
    observation: Link = None,
    threat_actor: Actors = None,
    attack_pattern: Patterns = None,
    cite: Annotated[
        list[str] | None, typer.Option(help="Evidence code to cite; repeatable")
    ] = None,
    locator: Annotated[str, typer.Option(help="Line range, offset or record id")] = "",
    excerpt: Annotated[str, typer.Option(help="Quoted text from the Evidence")] = "",
) -> None:
    """Record an Event."""
    st = state(ctx)
    body = {
        "time": time,
        "end_time": end,
        "description": description,
        "precision": precision,
        "kind": kind,
        "original_timestamp": original,
        "source_zone": zone,
        "observations": observation or [],
        "threat_actors": threat_actor or [],
        "attack_patterns": attack_pattern or [],
        "citations": [
            {"evidence": ev, "locator": locator, "excerpt": excerpt} for ev in cite or []
        ],
    }
    emit(st, st.api.post(_base(code), body), lambda e: f"Recorded {e['code']} at {_when(e)}")


@app.command()
def show(ctx: typer.Context, code: str, event: str) -> None:
    """Show an Event, its Clock Skew and Citations."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{event}"), _render_one)


@app.command()
def edit(
    ctx: typer.Context,
    code: str,
    event: str,
    description: Annotated[str | None, typer.Option()] = None,
    time: Annotated[str | None, typer.Option(help="With a timezone")] = None,
    end: Annotated[str | None, typer.Option("--end", help="With a timezone")] = None,
    precision: Annotated[str | None, typer.Option()] = None,
    kind: Annotated[str | None, typer.Option()] = None,
    original: Annotated[str | None, typer.Option()] = None,
    zone: Annotated[str | None, typer.Option()] = None,
    observation: Link = None,
    threat_actor: Actors = None,
    attack_pattern: Patterns = None,
    review_state: Annotated[
        str | None, typer.Option(help="proposed, accepted or rejected (Lead)")
    ] = None,
) -> None:
    """Change an Event. Giving a link option replaces that list."""
    st = state(ctx)
    given = {
        "description": description,
        "time": time,
        "end_time": end,
        "precision": precision,
        "kind": kind,
        "original_timestamp": original,
        "source_zone": zone,
        "observations": observation,
        "threat_actors": threat_actor,
        "attack_patterns": attack_pattern,
        "review_state": review_state,
    }
    body = {k: v for k, v in given.items() if v is not None}
    emit(st, st.api.patch(f"{_base(code)}/{event}", body), lambda e: f"Updated {e['code']}")


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    event: str,
    evidence: str,
    stance: Annotated[str, typer.Option(help="supports or refutes")] = "supports",
    locator: Annotated[str, typer.Option()] = "",
    excerpt: Annotated[str, typer.Option()] = "",
) -> None:
    """Cite an item of Evidence for an Event."""
    st = state(ctx)
    body = {"evidence": evidence, "stance": stance, "locator": locator, "excerpt": excerpt}
    made = st.api.post(f"{_base(code)}/{event}/citations", body)
    emit(st, made, lambda c: f"{event} now cites {c['evidence']} ({c['stance']})")


@app.command()
def delete(ctx: typer.Context, code: str, event: str) -> None:
    """Remove an Event recorded in error; it stays in the audit log."""
    st = state(ctx)
    st.api.delete(f"{_base(code)}/{event}")
    typer.echo(f"Removed {event}")
