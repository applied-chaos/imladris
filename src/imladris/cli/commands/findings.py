from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.commands.relationships import LABELS
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="findings",
    help="Findings: stated conclusions, and whether Evidence supports them",
    no_args_is_help=True,
)

Stance = Annotated[str, typer.Option(help="supports or refutes")]
Locator = Annotated[str, typer.Option(help="Line range, offset or record id")]
Excerpt = Annotated[str, typer.Option(help="Quoted text from the target")]
Confidence = Annotated[
    str | None, typer.Option(help="none, low, med, high or a STIX number from 0 to 100")
]


def _confidence(value: str | None) -> int | None:
    if value is None:
        return None
    if value in LABELS:
        return LABELS[value]
    if value.isdigit() and int(value) <= 100:
        return int(value)
    fail("--confidence is none, low, med, high or a number from 0 to 100")


def _base(code: str) -> str:
    return f"/incidents/{code}/findings"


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
        )
        for f in data["items"]
    ]
    c = data["counts"]
    summary = (
        f"{c['all']} Findings: {c['supported']} supported, {c['unsupported']} unsupported, "
        f"{c['refuted']} refuted, {c['cycle']} in a cycle"
    )
    head = ["CODE", "STATEMENT", "SUPPORT", "CONFIDENCE", "AUTHOR", "UPDATED", "WHY"]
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
        f"Confidence   {f['confidence_label'] or 'not stated'}",
        f"Author       {f['created_by']}",
        f"Updated      {utc(f['updated_at'])}",
    ]
    if f["narrative"]:
        lines += ["", f["narrative"]]
    for p in s["problems"]:
        lines.append(f"! {p['detail']}")
    if s["refuted_by"]:
        lines.append("Refuted by   " + ", ".join(r["code"] for r in s["refuted_by"]))
    if f["citations"]:
        rows = [
            (c["target"], c["stance"], c["label"] or "-", c["locator"] or "-", c["cited_by"])
            for c in f["citations"]
        ]
        lines += ["", table(rows, ["TARGET", "STANCE", "WHAT", "LOCATOR", "BY"])]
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
) -> None:
    """List an Incident's Findings, newest first."""
    st = state(ctx)
    emit(st, st.api.get(_base(code), params={"support": support}), _render_list)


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
    stance: Stance = "supports",
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """State a Finding. Any --cite applies the same stance, locator and excerpt."""
    st = state(ctx)
    body = {
        "statement": statement,
        "narrative": narrative,
        "confidence": _confidence(confidence),
        "citations": [
            {"target": t, "stance": stance, "locator": locator, "excerpt": excerpt}
            for t in cite or []
        ],
    }
    emit(st, st.api.post(_base(code), body), lambda f: f"Recorded {f['code']} ({f['state']})")


@app.command()
def edit(
    ctx: typer.Context,
    code: str,
    finding: str,
    statement: Annotated[str | None, typer.Option()] = None,
    narrative: Annotated[str | None, typer.Option()] = None,
    confidence: Confidence = None,
) -> None:
    """Change a Finding's statement, narrative or Confidence."""
    st = state(ctx)
    body: dict[str, Any] = {}
    if statement is not None:
        body["statement"] = statement
    if narrative is not None:
        body["narrative"] = narrative
    if confidence is not None:
        body["confidence"] = _confidence(confidence)
    if not body:
        fail("Nothing to change: give --statement, --narrative or --confidence")
    emit(st, st.api.patch(f"{_base(code)}/{finding}", body), lambda f: f"Updated {f['code']}")


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    finding: str,
    target: Annotated[str, typer.Argument(help="EV-, RL-, EVT- or FD- code")],
    stance: Stance = "supports",
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite Evidence, a Relationship, an Event or another Finding."""
    st = state(ctx)
    body = {"target": target, "stance": stance, "locator": locator, "excerpt": excerpt}
    made = st.api.post(f"{_base(code)}/{finding}/citations", body)
    emit(st, made, lambda c: f"{finding} now cites {c['target']} ({c['stance']})")


@app.command()
def uncite(ctx: typer.Context, code: str, finding: str, citation: str) -> None:
    """Withdraw a Citation by its id (see `show --json`)."""
    st = state(ctx)
    st.api.delete(f"{_base(code)}/{finding}/citations/{citation}")
    typer.echo(f"Withdrew the Citation from {finding}")


@app.command()
def delete(ctx: typer.Context, code: str, finding: str) -> None:
    """Remove a Finding recorded in error; it stays in the audit log."""
    st = state(ctx)
    st.api.delete(f"{_base(code)}/{finding}")
    typer.echo(f"Removed {finding}")
