from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table

app = typer.Typer(
    name="search",
    help="Search records you may read: by reference, Entity Identifier, words or filters",
    invoke_without_command=True,
    context_settings={"allow_interspersed_args": True},
)


def _what(hit: dict[str, Any]) -> str:
    if hit["content_withheld"]:
        return "(content withheld)"
    return f"{hit['title'] or ''}{' (retracted)' if hit['retracted'] else ''}"[:70]


def _render(result: dict[str, Any]) -> str:
    if not result["data"]:
        out = "Nothing found among the records you can read."
    else:
        out = table(
            [
                (h["reference"], h["kind"], h["incident_reference"] or "-", h["matched"], _what(h))
                for h in result["data"]
            ],
            ["REF", "KIND", "INCIDENT", "MATCH", "WHAT"],
        )
    notes = []
    if result["truncated"]:
        notes.append("Warning: too many candidates were read; narrow the search.")
    if result["next_cursor"] is not None:
        notes.append("More results exist: use --all or a smaller --limit with narrower filters.")
    return "\n".join([out, *notes])


@app.callback()
def search(
    ctx: typer.Context,
    query: Annotated[
        str | None,
        typer.Argument(help="A reference or UUID (OBS-12), or words (phrase, or, -excluded)"),
    ] = None,
    identifier: Annotated[
        str | None, typer.Option("--identifier", help="An Entity Identifier value")
    ] = None,
    namespace: Annotated[
        str | None, typer.Option("--namespace", help="Namespace of --identifier (ip, hostname...)")
    ] = None,
    at: Annotated[
        str | None,
        typer.Option("--at", help="Look the identifier up at this instant (default now)"),
    ] = None,
    incident: Annotated[str | None, typer.Option("--incident", help="Incident (INC-1)")] = None,
    entity: Annotated[
        str | None, typer.Option("--entity", help="Only records about this Entity (ENT-1)")
    ] = None,
    kind: Annotated[
        str | None,
        typer.Option(
            "--kind",
            help="incident, evidence, observation, assertion, action, entity or investigation",
        ),
    ] = None,
    type_: Annotated[
        str | None,
        typer.Option("--type", help="An OCSF class name, Assertion type or Action purpose"),
    ] = None,
    from_: Annotated[
        str | None, typer.Option("--from", help="Only records overlapping this instant on")
    ] = None,
    to: Annotated[
        str | None, typer.Option("--to", help="Only records overlapping up to this instant")
    ] = None,
    confidence: Annotated[
        str | None, typer.Option("--confidence", help="Assertions only: unknown, low, medium, high")
    ] = None,
    disposition: Annotated[
        str | None,
        typer.Option("--disposition", help="Assertions only: proposed, accepted, disputed..."),
    ] = None,
    review_status: Annotated[
        str | None,
        typer.Option("--review-status", help="Assertions only: unreviewed, reviewed or stale"),
    ] = None,
    limit: Annotated[int, typer.Option("--limit", min=1, max=200, help="Results per page")] = 50,
    all_: Annotated[bool, typer.Option("--all", help="Follow every page")] = False,
) -> None:
    """Search, best match first. Only what you may read is returned; there is no total."""
    st = state(ctx)
    params = {
        k: v
        for k, v in {
            "q": query,
            "identifier": identifier,
            "namespace": namespace,
            "at": at,
            "incident": incident,
            "entity": entity,
            "kind": kind,
            "type": type_,
            "from": from_,
            "to": to,
            "confidence": confidence,
            "disposition": disposition,
            "review_status": review_status,
            "limit": str(limit),
        }.items()
        if v
    }
    result: dict[str, Any] = {}
    while True:
        page = st.api.get("/search", params=params)
        if not result:
            result = page
        else:
            result["data"].extend(page["data"])
            result["truncated"] = result["truncated"] or page["truncated"]
            result["next_cursor"] = page["next_cursor"]
        if not all_ or page["next_cursor"] is None:
            break
        params["cursor"] = page["next_cursor"]
    emit(st, result, _render)
