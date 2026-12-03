from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.commands.observations import _window
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="relationships",
    help="Relationships: typed, directed links between Observations, citing Evidence",
    no_args_is_help=True,
)

LABELS = {"none": 0, "low": 15, "med": 50, "high": 85}

Confidence = Annotated[
    str | None, typer.Option(help="none, low, med, high or a STIX number from 0 to 100")
]
Stance = Annotated[str, typer.Option(help="supports or refutes")]
Locator = Annotated[str, typer.Option(help="Line range, offset or record id")]
Excerpt = Annotated[str, typer.Option(help="Quoted text from the Evidence")]


def _confidence(value: str | None) -> int | None:
    if value is None:
        return None
    if value in LABELS:
        return LABELS[value]
    if value.isdigit() and int(value) <= 100:
        return int(value)
    fail("--confidence is none, low, med, high or a number from 0 to 100")


def _base(code: str) -> str:
    return f"/incidents/{code}/relationships"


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
) -> None:
    """List an Incident's Relationships."""
    st = state(ctx)
    params = {"observation": observation} if observation else {}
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
    stance: Stance = "supports",
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Link two Observations. Any --cite applies the same stance, locator and excerpt."""
    st = state(ctx)
    body = {
        "type": type_,
        "source": source,
        "target": target,
        "start_time": start,
        "stop_time": stop,
        "confidence": _confidence(confidence),
        "description": description,
        "citations": [
            {"evidence": ev, "stance": stance, "locator": locator, "excerpt": excerpt}
            for ev in cite or []
        ],
    }
    created = st.api.post(_base(code), body)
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
    stance: Stance = "supports",
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite an item of Evidence for a Relationship."""
    st = state(ctx)
    body = {"evidence": evidence, "stance": stance, "locator": locator, "excerpt": excerpt}
    made = st.api.post(f"{_base(code)}/{relationship}/citations", body)
    emit(st, made, lambda c: f"{relationship} now cites {c['evidence']} ({c['stance']})")


@app.command()
def delete(ctx: typer.Context, code: str, relationship: str) -> None:
    """Remove a Relationship recorded in error; it stays in the audit log."""
    st = state(ctx)
    st.api.delete(f"{_base(code)}/{relationship}")
    typer.echo(f"Removed {relationship}")
