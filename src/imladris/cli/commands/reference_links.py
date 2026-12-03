from typing import Annotated, Any

import typer

from imladris.cli.options import (
    Confidence,
    Excerpt,
    Locator,
    Stance,
    citations,
    confidence_value,
)
from imladris.cli.output import emit, state, table

app = typer.Typer(
    name="reference-links",
    help="Links from an Incident's records to Reference Data: attributed-to and uses",
    no_args_is_help=True,
)


def _base(code: str) -> str:
    return f"/incidents/{code}/reference-links"


def _render_list(items: list[dict[str, Any]]) -> str:
    rows = [
        (
            x["code"],
            f"{x['source']} {x['source_name']}",
            x["type"],
            f"{x['reference']['external_id'] or x['reference']['code']} {x['reference']['name']}",
            x["confidence_label"] or "-",
            x["review_state"],
            len(x["citations"]),
        )
        for x in items
    ]
    return table(rows, ["CODE", "FROM", "TYPE", "TO", "CONFIDENCE", "REVIEW STATE", "CITATIONS"])


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    source: Annotated[str, typer.Argument(help="Threat Actor, Finding or Event code")],
    type_: Annotated[str, typer.Argument(metavar="TYPE", help="attributed-to or uses")],
    reference: Annotated[str, typer.Argument(help="REF- code or ATT&CK id")],
    confidence: Confidence = None,
    description: Annotated[str, typer.Option()] = "",
    cite: Annotated[
        list[str] | None, typer.Option(help="Evidence code, or CODE:locator; repeatable")
    ] = None,
) -> None:
    """Record that SOURCE is attributed-to an Intrusion Set or uses an Attack Pattern."""
    st = state(ctx)
    body = {
        "type": type_,
        "source": source,
        "reference": reference,
        "confidence": confidence_value(confidence),
        "description": description,
        "citations": citations(cite),
    }
    made = st.api.post(_base(code), body)
    emit(
        st,
        made,
        lambda x: (
            f"Recorded {x['code']} {x['source']} {x['type']} {x['reference']['name']}"
            f" ({x['review_state']})"
        ),
    )


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    source: Annotated[str | None, typer.Option()] = None,
    reference: Annotated[str | None, typer.Option()] = None,
) -> None:
    """List an Incident's links to Reference Data."""
    st = state(ctx)
    params = {k: v for k, v in {"source": source, "reference": reference}.items() if v}
    emit(st, st.api.get(_base(code), params=params), _render_list)


@app.command()
def delete(ctx: typer.Context, code: str, link: str) -> None:
    """Remove a link recorded in error; it stays in the audit log."""
    st = state(ctx)
    st.api.delete(f"{_base(code)}/{link}")
    emit(st, {"deleted": link}, lambda _: f"Removed {link}")


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    link: str,
    evidence: str,
    stance: Stance = "supports",
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite an item of Evidence for a link."""
    st = state(ctx)
    body = {"evidence": evidence, "stance": stance, "locator": locator, "excerpt": excerpt}
    made = st.api.post(f"{_base(code)}/{link}/citations", body)
    emit(st, made, lambda c: f"{link} now cites {c['evidence']} ({c['stance']})")
