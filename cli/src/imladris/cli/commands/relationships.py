from typing import Annotated, Any

import typer

from imladris.cli.commands.observations import _window
from imladris.cli.options import (
    CitationVersion,
    Confidence,
    Excerpt,
    Locator,
    RecordVersion,
    SavedOption,
    Stance,
    StanceOption,
    TagColour,
    TagNames,
    apply_tags,
    citation_body,
    cite_record,
    incident_path,
    remove_record,
    resolve_filter,
    tags_text,
    withdraw_citation,
)
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="relationships",
    help="Relationships: typed, directed links between Observations, citing Evidence",
    no_args_is_help=True,
)


def _base(code: str) -> str:
    return incident_path(code, "relationships")


def _render_list(items: list[dict[str, Any]]) -> str:
    rows = [
        (
            r["code"],
            f"{r['source']['code']} {r['source']['name']}",
            r["type"],
            f"{r['target']['code']} {r['target']['name']}",
            _window(r),
            r["confidence_label"] or "-",
            len(r["citations"]),
        )
        for r in items
    ]
    return table(rows, ["CODE", "FROM", "TYPE", "TO", "TIME RANGE", "CONFIDENCE", "CITATIONS"])


def _render_one(r: dict[str, Any]) -> str:
    head = (
        f"{r['code']}  {r['source']['code']} {r['source']['name']} "
        f"{r['type']} {r['target']['code']} {r['target']['name']}"
    )
    lines = [
        head,
        f"Time range   {_window(r)}",
        f"Confidence   {r['confidence_label'] or 'not stated'}",
        f"Recorded     {utc(r['created_at'])} by {r['created_by']}",
    ]
    if r["description"]:
        lines.append(f"Description  {r['description']}")
    if tags_text(r):
        lines.append(f"Tags         {tags_text(r)}")
    if r["citations"]:
        rows = [
            (c["evidence"], c["stance"], c["locator"] or "-", c["excerpt"] or "-")
            for c in r["citations"]
        ]
        lines += ["", table(rows, ["EVIDENCE", "STANCE", "LOCATOR", "EXCERPT"])]
    return "\n".join(lines)


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    observation: Annotated[str | None, typer.Option(help="Only those touching this code")] = None,
    filter_: Annotated[
        str | None,
        typer.Option(
            "--filter",
            help="field:value terms (type, observation, state, author, tag, category, "
            "highlighted), e.g. 'type:resolves-to -state:rejected tag:c2'",
        ),
    ] = None,
    saved: SavedOption = None,
) -> None:
    """List an Incident's Relationships."""
    st = state(ctx)
    filter_ = resolve_filter(st, code, "relationships", filter_, saved)
    params = {k: v for k, v in {"observation": observation, "filter": filter_}.items() if v}
    emit(st, st.api.get(_base(code), params=params), _render_list)


@app.command()
def show(ctx: typer.Context, code: str, relationship: str) -> None:
    """Show a Relationship and its Citations."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{relationship}"), _render_one)


@app.command()
def types(ctx: typer.Context, code: str) -> None:
    """List the Relationship vocabulary and the kinds each type joins."""
    st = state(ctx)

    def render(items: list[dict[str, Any]]) -> str:
        rows = [
            (
                t["name"],
                "any" if t["pairs"] is None else ", ".join(f"{s} -> {d}" for s, d in t["pairs"]),
            )
            for t in items
        ]
        return table(rows, ["TYPE", "JOINS"])

    emit(st, st.api.get(f"/incidents/{code}/relationship-types"), render)


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    source: str,
    type_: Annotated[str, typer.Argument(metavar="TYPE", help="e.g. resolves-to, related-to")],
    target: str,
    start: Annotated[str | None, typer.Option("--from", help="Valid from, with a timezone")] = None,
    stop: Annotated[str | None, typer.Option("--to", help="Valid until, with a timezone")] = None,
    confidence: Confidence = None,
    description: Annotated[str, typer.Option()] = "",
    cite: Annotated[
        list[str] | None, typer.Option(help="Evidence code to cite; repeatable")
    ] = None,
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Link two Observations. Any --cite applies the same stance, locator and excerpt."""
    st = state(ctx)
    body = {
        "type": type_,
        "source": source,
        "target": target,
        "start_time": start,
        "stop_time": stop,
        "confidence": confidence,
        "description": description,
        "citations": [citation_body("evidence", ev, stance, locator, excerpt) for ev in cite or []],
    }
    created = st.api.post(_base(code), body)
    apply_tags(st, f"{_base(code)}/{created['code']}", tag, tag_colour)
    emit(
        st,
        created,
        lambda r: f"Recorded {r['code']} {r['source']['code']} {r['type']} {r['target']['code']}",
    )


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    relationship: str,
    evidence: str,
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite an item of Evidence for a Relationship."""
    cite_record(
        state(ctx),
        f"{_base(code)}/{relationship}/citations",
        relationship,
        "evidence",
        evidence,
        stance,
        locator,
        excerpt,
    )


@app.command()
def delete(ctx: typer.Context, code: str, relationship: str, version: RecordVersion) -> None:
    """Remove a Relationship recorded in error; it stays in the audit log."""
    remove_record(state(ctx), f"{_base(code)}/{relationship}", relationship, version)


@app.command()
def uncite(
    ctx: typer.Context, code: str, relationship: str, citation_id: str, version: CitationVersion
) -> None:
    """Withdraw a Citation added in error; it stays in the history."""
    withdraw_citation(
        state(ctx),
        f"{_base(code)}/{relationship}/citations/{citation_id}",
        citation_id,
        version=version,
    )
