from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="action",
    help="Actions: what staff or Agents did or planned in response (never attacker activity)",
    no_args_is_help=True,
)

INCIDENT = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")
ACTION = typer.Argument(metavar="ACTION", help="Action reference (ACT-1) or id")
STATUSES = "planned, attempted, completed, verified, failed or cancelled"
PURPOSES = "containment, remediation, investigation or other"


def _when(a: dict[str, Any]) -> str:
    earliest, latest = a["occurred_earliest"], a["occurred_latest"]
    if earliest is None and latest is None:
        return a["source_timestamp"] or "time unknown"
    if earliest == latest:
        return utc(earliest)
    return f"{utc(earliest) if earliest else '...'} to {utc(latest) if latest else '...'}"


def _render(a: dict[str, Any]) -> str:
    targets = ", ".join(f"{t['reference']} ({t['name']})" for t in a["targets"])
    support = ", ".join(o["reference"] for o in a["supporting"]) or "none"
    lines = [
        f"{a['reference']}  {a['summary']}",
        f"Status {a['status']}, purpose {a['purpose']}, by {a['actor']}",
        f"When: {_when(a)}",
        f"Targets: {targets}",
        f"Verified by: {support}",
    ]
    if a["outcome"]:
        lines.append(f"Outcome: {a['outcome']}")
    if a["verification_unsupported"]:
        lines.append("Warning: every Observation that showed the result has been retracted")
    if a["next_statuses"]:
        lines.append(f"May become: {', '.join(a['next_statuses'])}")
    lines.append(f"Revision {a['revision_number']} ({a['revision_id']}) by {a['recorded_by']}")
    return "\n".join(lines)


def _rows(actions: list[dict[str, Any]]) -> str:
    return table(
        [
            (
                a["reference"],
                a["status"],
                a["purpose"],
                ", ".join(t["name"] for t in a["targets"]),
                a["actor"],
                a["summary"][:50],
            )
            for a in actions
        ],
        ["REF", "STATUS", "PURPOSE", "TARGETS", "WHO", "WHAT"],
    )


def _occurred(earliest: str | None, latest: str | None, text: str | None) -> dict[str, Any]:
    return {"earliest": earliest, "latest": latest, "source_timestamp": text}


@app.command("list")
def list_(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    status: Annotated[str | None, typer.Option("--status", help=f"One of {STATUSES}")] = None,
    purpose: Annotated[str | None, typer.Option("--purpose", help=f"One of {PURPOSES}")] = None,
    entity: Annotated[
        str | None, typer.Option("--entity", help="Only Actions on this Entity (ENT-1)")
    ] = None,
) -> None:
    """List the Incident's Actions, by reference."""
    st = state(ctx)
    params = {
        k: v for k, v in {"status": status, "purpose": purpose, "entity": entity}.items() if v
    }
    emit(st, all_rows(st.api, f"/incidents/{incident}/actions", params), _rows)


@app.command("for-entity")
def for_entity(
    ctx: typer.Context,
    entity: Annotated[str, typer.Argument(metavar="ENTITY", help="Entity reference (ENT-1)")],
) -> None:
    """List the Actions on an Entity across every Incident you can read."""
    st = state(ctx)
    emit(st, all_rows(st.api, f"/entities/{entity}/actions"), _rows)


@app.command()
def show(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    action: Annotated[str, ACTION],
    as_of: Annotated[
        str | None, typer.Option("--as-of", help="Show it as recorded at this instant (ISO 8601)")
    ] = None,
) -> None:
    """Show one Action."""
    st = state(ctx)
    params = {"as_of": as_of} if as_of else None
    emit(st, st.api.get(f"/incidents/{incident}/actions/{action}", params=params), _render)


@app.command()
def history(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    action: Annotated[str, ACTION],
) -> None:
    """List every Revision of an Action, newest first."""
    st = state(ctx)
    rows = all_rows(st.api, f"/incidents/{incident}/actions/{action}/revisions")
    emit(
        st,
        rows,
        lambda rs: table(
            [
                (
                    r["number"],
                    utc(r["recorded_at"]),
                    r["recorded_by"],
                    r["status"],
                    r["reason"] or "",
                )
                for r in rs
            ],
            ["REV", "RECORDED", "BY", "STATUS", "WHY"],
        ),
    )


@app.command()
def record(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    summary: Annotated[str, typer.Option("--summary", help="What was or will be done")],
    actor: Annotated[
        str, typer.Option("--actor", help="Who did or will do it: a person, team, tool or Agent")
    ],
    purpose: Annotated[str, typer.Option("--purpose", help=f"One of {PURPOSES}")],
    target: Annotated[
        list[str], typer.Option("--target", help="Entity (ENT-1) acted on; repeat for several")
    ],
    status: Annotated[str, typer.Option("--status", help=f"One of {STATUSES}")] = "planned",
    outcome: Annotated[str | None, typer.Option("--outcome")] = None,
    occurred_from: Annotated[
        str | None, typer.Option("--from", help="Earliest time, ISO 8601 with zone")
    ] = None,
    occurred_until: Annotated[
        str | None, typer.Option("--until", help="Latest time, ISO 8601 with zone")
    ] = None,
    time_text: Annotated[
        str | None, typer.Option("--time-text", help="The time as originally worded")
    ] = None,
    evidence: Annotated[
        list[str] | None,
        typer.Option(
            "--evidence", help="Observation (OBS-3) that shows the result; verified needs one"
        ),
    ] = None,
    reason: Annotated[str | None, typer.Option("--reason")] = None,
) -> None:
    """Record an Action. It starts at any status; `verified` needs --evidence."""
    st = state(ctx)
    body = {
        "summary": summary,
        "actor": actor,
        "purpose": purpose,
        "status": status,
        "outcome": outcome,
        "occurred": _occurred(occurred_from, occurred_until, time_text),
        "targets": target,
        "supporting_observations": evidence or [],
        "reason": reason,
    }
    emit(
        st, st.api.post(f"/incidents/{incident}/actions", body), lambda a: f"Recorded {_render(a)}"
    )


@app.command()
def revise(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    action: Annotated[str, ACTION],
    reason: Annotated[str, typer.Option("--reason", help="Why you are changing it")],
    status: Annotated[str | None, typer.Option("--status", help=f"One of {STATUSES}")] = None,
    summary: Annotated[str | None, typer.Option("--summary")] = None,
    actor: Annotated[str | None, typer.Option("--actor")] = None,
    purpose: Annotated[str | None, typer.Option("--purpose")] = None,
    outcome: Annotated[str | None, typer.Option("--outcome")] = None,
    occurred_from: Annotated[str | None, typer.Option("--from")] = None,
    occurred_until: Annotated[str | None, typer.Option("--until")] = None,
    time_text: Annotated[str | None, typer.Option("--time-text")] = None,
    add_target: Annotated[
        list[str] | None, typer.Option("--add-target", help="Another Entity (ENT-1) acted on")
    ] = None,
    add_evidence: Annotated[
        list[str] | None,
        typer.Option("--add-evidence", help="Another Observation (OBS-3) that shows the result"),
    ] = None,
) -> None:
    """Record a new Revision of an Action: read the current one, apply your changes, send it.

    A status that cannot follow the current one is refused, naming those that can.
    """
    st = state(ctx)
    current = st.api.get(f"/incidents/{incident}/actions/{action}")
    body = {
        "summary": summary or current["summary"],
        "actor": actor or current["actor"],
        "purpose": purpose or current["purpose"],
        "status": status or current["status"],
        "outcome": outcome if outcome is not None else current["outcome"],
        "occurred": _occurred(
            occurred_from or current["occurred_earliest"],
            occurred_until or current["occurred_latest"],
            time_text if time_text is not None else current["source_timestamp"],
        ),
        "targets": [
            *[t["reference"] for t in current["targets"]],
            *(add_target or []),
        ],
        "supporting_observations": [
            *[o["reference"] for o in current["supporting"]],
            *(add_evidence or []),
        ],
        "based_on": current["revision_id"],
        "reason": reason,
    }
    emit(
        st,
        st.api.patch(f"/incidents/{incident}/actions/{action}", body),
        lambda a: f"Revised {_render(a)}",
    )
