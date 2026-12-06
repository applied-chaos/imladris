from typing import Annotated, Any

import typer

from imladris.cli.options import (
    CitationVersion,
    Confidence,
    Excerpt,
    Locator,
    RecordVersion,
    Stance,
    StanceOption,
    TagColour,
    TagNames,
    apply_tags,
    citations,
    cite_record,
    incident_path,
    remove_record,
    withdraw_citation,
)
from imladris.cli.output import emit, state, table

app = typer.Typer(
    name="reference-links",
    help="Links from records to Reference Data: attributed-to, uses, targets, sample-of",
    no_args_is_help=True,
)


def _base(code: str) -> str:
    return incident_path(code, "reference-links")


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
    source: Annotated[
        str, typer.Argument(help="Threat Actor, Finding, Event or File (sample-of) code")
    ],
    type_: Annotated[
        str, typer.Argument(metavar="TYPE", help="attributed-to, uses, targets or sample-of")
    ],
    reference: Annotated[
        str, typer.Argument(help="REF- code or ATT&CK id (Malware and Tool for sample-of)")
    ],
    confidence: Confidence = None,
    description: Annotated[str, typer.Option()] = "",
    cite: Annotated[
        list[str] | None, typer.Option(help="Evidence code, or CODE:locator; repeatable")
    ] = None,
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Record that SOURCE is attributed-to an Intrusion Set, uses an Attack Pattern, Malware or
    Tool, targets a Vulnerability, or (a File) is a sample-of Malware or a Tool."""
    st = state(ctx)
    body = {
        "type": type_,
        "source": source,
        "reference": reference,
        "confidence": confidence,
        "description": description,
        "citations": citations(cite),
    }
    made = st.api.post(_base(code), body)
    apply_tags(st, f"{_base(code)}/{made['code']}", tag, tag_colour)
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
def delete(ctx: typer.Context, code: str, link: str, version: RecordVersion) -> None:
    """Remove a link recorded in error; it stays in the audit log."""
    remove_record(state(ctx), f"{_base(code)}/{link}", link, version)


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    link: str,
    evidence: str,
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite an item of Evidence for a link."""
    cite_record(
        state(ctx),
        f"{_base(code)}/{link}/citations",
        link,
        "evidence",
        evidence,
        stance,
        locator,
        excerpt,
    )


@app.command()
def uncite(
    ctx: typer.Context, code: str, link: str, citation_id: str, version: CitationVersion
) -> None:
    """Withdraw a Citation added in error; it stays in the history."""
    withdraw_citation(
        state(ctx),
        f"{_base(code)}/{link}/citations/{citation_id}",
        citation_id,
        version=version,
    )
