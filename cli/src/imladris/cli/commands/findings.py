from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.options import (
    Confidence,
    Excerpt,
    Locator,
    SavedOption,
    Stance,
    StanceOption,
    TagColour,
    TagNames,
    apply_tags,
    citation_body,
    cite_record,
    incident_path,
    resolve_filter,
    tags_text,
    withdraw_citation,
)
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="findings",
    help="Findings: stated conclusions, and whether Evidence supports them",
    no_args_is_help=True,
)


RecordVersion = Annotated[
    int, typer.Option("--version", help="Version of the record you read (see `show`)")
]


def _base(code: str) -> str:
    return incident_path(code, "findings")


def _render_list(data: dict[str, Any]) -> str:
    rows = [
        (
            f["code"],
            f["statement"],
            f["state"],
            f["confidence_label"] or "-",
            f["created_by"],
            utc(f["updated_at"]),
            f["why"] or "",
            tags_text(f) or "-",
        )
        for f in data["items"]
    ]
    c = data["counts"]
    summary = (
        f"{c['all']} Findings: {c['supported']} supported, {c['unsupported']} unsupported, "
        f"{c['refuted']} refuted, {c['cycle']} in a cycle"
    )
    head = ["CODE", "STATEMENT", "SUPPORT", "CONFIDENCE", "AUTHOR", "UPDATED", "WHY", "TAGS"]
    return f"{table(rows, head)}\n\n{summary}"


def _render_tree(node: dict[str, Any], depth: int = 0) -> list[str]:
    marks = {"evidence": "ends in Evidence", None: ""}
    end = marks.get(node["end"], node["end"] and node["end"].replace("_", " "))
    counted = "" if node["counted"] else " (not counted)"
    text = f"{'  ' * depth}{node['code']} {node['kind']}{counted}"
    lines = [f"{text}  {end}".rstrip()]
    for child in node["children"]:
        lines += _render_tree(child, depth + 1)
    return lines


def _render_one(f: dict[str, Any]) -> str:
    s = f["support"]
    lines = [
        f"{f['code']}  {f['statement']}",
        f"Support      {f['state']}",
        f"Review State {f['review_state']}",
        f"Confidence   {f['confidence_label'] or 'not stated'}",
        f"Author       {f['created_by']}",
        f"Updated      {utc(f['updated_at'])}",
    ]
    if "version" in f:
        lines.append(f"Version      {f['version']}")
    if tags_text(f):
        lines.append(f"Tags         {tags_text(f)}")
    if f["narrative"]:
        lines += ["", f["narrative"]]
    for p in s["problems"]:
        lines.append(f"! {p['detail']}")
    if s["refuted_by"]:
        lines.append("Refuted by   " + ", ".join(r["code"] for r in s["refuted_by"]))
    if f["citations"]:
        rows = [
            (
                c["id"],
                c.get("version", "-"),
                c["target"],
                c["stance"],
                c["label"] or "-",
                c["locator"] or "-",
                c["cited_by"],
            )
            for c in f["citations"]
        ]
        lines += [
            "",
            table(rows, ["CITATION", "VERSION", "TARGET", "STANCE", "WHAT", "LOCATOR", "BY"]),
        ]
    else:
        lines += ["", "Cites nothing."]
    lines += ["", "Support chain", *_render_tree(s["tree"])]
    if f["cited_by"]:
        lines += ["", "Cited by     " + ", ".join(c["code"] for c in f["cited_by"])]
    return "\n".join(lines)


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    support: Annotated[
        str, typer.Option(help="all, supported, unsupported, refuted or cycle")
    ] = "all",
    filter_: Annotated[
        str | None,
        typer.Option(
            "--filter",
            help="field:value terms (support, confidence, state, author, import, tag, "
            "highlighted, tlp, pap, created, updated), e.g. 'confidence:>=60 -tag:noise'",
        ),
    ] = None,
    saved: SavedOption = None,
) -> None:
    """List an Incident's Findings, newest first."""
    st = state(ctx)
    filter_ = resolve_filter(st, code, "findings", filter_, saved)
    params = {"support": support, **({"filter": filter_} if filter_ else {})}
    emit(st, st.api.get(_base(code), params=params), _render_list)


@app.command()
def show(ctx: typer.Context, code: str, finding: str) -> None:
    """Show a Finding, its Citations and its support chain."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{finding}"), _render_one)


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    statement: str,
    narrative: Annotated[str, typer.Option()] = "",
    confidence: Confidence = None,
    cite: Annotated[
        list[str] | None, typer.Option(help="Evidence, Relationship or Finding code; repeatable")
    ] = None,
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """State a Finding. Any --cite applies the same stance, locator and excerpt."""
    st = state(ctx)
    body = {
        "statement": statement,
        "narrative": narrative,
        "confidence": confidence,
        "citations": [citation_body("target", t, stance, locator, excerpt) for t in cite or []],
    }
    created = st.api.post(_base(code), body)
    apply_tags(st, f"{_base(code)}/{created['code']}", tag, tag_colour)
    emit(st, created, lambda f: f"Recorded {f['code']} ({f['state']})")


@app.command()
def edit(
    ctx: typer.Context,
    code: str,
    finding: str,
    version: RecordVersion,
    statement: Annotated[str | None, typer.Option()] = None,
    narrative: Annotated[str | None, typer.Option()] = None,
    confidence: Confidence = None,
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Change a Finding's statement, narrative or Confidence; --tag only adds."""
    st = state(ctx)
    body: dict[str, Any] = {}
    if statement is not None:
        body["statement"] = statement
    if narrative is not None:
        body["narrative"] = narrative
    if confidence is not None:
        body["confidence"] = confidence
    if not body and not tag:
        fail("Nothing to change: give --statement, --narrative, --confidence or --tag")
    updated = (
        st.api.patch(f"{_base(code)}/{finding}", {**body, "version": version})
        if body
        else {"code": finding}
    )
    apply_tags(st, f"{_base(code)}/{finding}", tag, tag_colour)
    emit(st, updated, lambda f: f"Updated {f['code']}")


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    finding: str,
    target: Annotated[str, typer.Argument(help="EV-, RL-, EVT- or FD- code")],
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite Evidence, a Relationship, an Event or another Finding."""
    cite_record(
        state(ctx),
        f"{_base(code)}/{finding}/citations",
        finding,
        "target",
        target,
        stance,
        locator,
        excerpt,
    )


@app.command()
def uncite(
    ctx: typer.Context,
    code: str,
    finding: str,
    citation: str,
    version: Annotated[int, typer.Option("--version", help="Citation version (see `show`)")],
) -> None:
    """Withdraw a Citation by its id (see `show`)."""
    withdraw_citation(
        state(ctx), f"{_base(code)}/{finding}/citations/{citation}", citation, version=version
    )


@app.command()
def delete(ctx: typer.Context, code: str, finding: str, version: RecordVersion) -> None:
    """Remove a Finding recorded in error; it stays in the audit log."""
    st = state(ctx)
    st.api.delete(f"{_base(code)}/{finding}", params={"version": version})
    emit(st, {"deleted": finding}, lambda _: f"Removed {finding}")
