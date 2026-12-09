from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="timeline",
    help="The master timeline: Observations, Assertions and Actions on parallel tracks",
    no_args_is_help=True,
)

INCIDENT = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")
PAGE_SIZE = "200"


def _when(item: dict[str, Any]) -> str:
    time = item["time"]
    earliest, latest = time["earliest"], time["latest"]
    if earliest is None and latest is None:
        return time["source_timestamp"] or "time unknown"
    if earliest == latest:
        text = utc(earliest)
    else:
        text = f"{utc(earliest) if earliest else '...'} to {utc(latest) if latest else '...'}"
    return f"{text} (skew {time['skew']['offset_seconds']:+d}s)" if time["skew"] else text


def _what(item: dict[str, Any]) -> str:
    if item["content_withheld"]:
        return "(content withheld)"
    return f"{item['title']}{' (retracted)' if item['retracted'] else ''}"[:60]


def _state(item: dict[str, Any]) -> str:
    if item["kind"] == "assertion":
        return " ".join(
            str(v) for v in (item["confidence"], item["disposition"], item["review_status"]) if v
        )
    return item["status"] or ""


def _rows(items: list[dict[str, Any]]) -> str:
    return table(
        [
            (
                i["reference"],
                i["track"],
                i["type"],
                _what(i),
                _when(i),
                _state(i),
                " ".join(sorted({e["evidence_reference"] for e in i["evidence"]})),
            )
            for i in items
        ],
        ["REF", "TRACK", "TYPE", "WHAT", "WHEN", "STATE", "EVIDENCE"],
    )


def _render(timeline: dict[str, Any]) -> str:
    parts = [_rows(timeline["data"]) if timeline["data"] else "No items with a known time."]
    if timeline["unknown"]:
        parts.append("\nTime unknown (not placed on a track):\n" + _rows(timeline["unknown"]))
        if timeline["unknown_truncated"]:
            parts.append("More items with no known time exist than are shown.")
    if timeline["truncated"]:
        parts.append("Warning: the Incident has more records than the timeline reads; narrow it.")
    return "\n".join(parts)


@app.command()
def show(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    entity: Annotated[
        str | None, typer.Option("--entity", help="Only items about this Entity (ENT-1)")
    ] = None,
    kind: Annotated[
        str | None, typer.Option("--kind", help="observation, assertion or action")
    ] = None,
    track: Annotated[
        str | None,
        typer.Option(
            "--track", help="attacker, exfiltration, defender, remediation or investigation"
        ),
    ] = None,
    type_: Annotated[
        str | None,
        typer.Option("--type", help="An Assertion type, Action purpose or OCSF class name"),
    ] = None,
    confidence: Annotated[
        str | None,
        typer.Option("--confidence", help="unknown, low, medium or high (Assertions only)"),
    ] = None,
    review_status: Annotated[
        str | None,
        typer.Option("--review-status", help="unreviewed, reviewed or stale (Assertions only)"),
    ] = None,
    from_: Annotated[
        str | None, typer.Option("--from", help="Only items overlapping this instant on (ISO 8601)")
    ] = None,
    to: Annotated[
        str | None, typer.Option("--to", help="Only items overlapping up to this instant")
    ] = None,
    as_of: Annotated[
        str | None, typer.Option("--as-of", help="The Incident as recorded at this instant")
    ] = None,
) -> None:
    """Show the Incident's timeline, oldest first, with items of unknown time listed apart."""
    st = state(ctx)
    params = {
        k: v
        for k, v in {
            "entity": entity,
            "kind": kind,
            "track": track,
            "type": type_,
            "confidence": confidence,
            "review_status": review_status,
            "from": from_,
            "to": to,
            "as_of": as_of,
            "limit": PAGE_SIZE,
        }.items()
        if v
    }
    timeline: dict[str, Any] = {}
    while True:
        page = st.api.get(f"/incidents/{incident}/timeline", params=params)
        if not timeline:
            timeline = page
        else:
            timeline["data"].extend(page["data"])
        if page["next_cursor"] is None:
            break
        params["cursor"] = page["next_cursor"]
    timeline["next_cursor"] = None
    emit(st, timeline, _render)
