from typing import Annotated, Any

import typer

from imladris.cli.client import fail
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
    citations,
    cite_record,
    incident_path,
    remove_record,
    resolve_filter,
    tags_text,
    withdraw_citation,
)
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="verdicts",
    help="Verdicts: claims that an Observation is malicious, suspicious, benign or unknown",
    no_args_is_help=True,
)


def _base(code: str) -> str:
    return incident_path(code, "verdicts")


def _render_list(items: list[dict[str, Any]]) -> str:
    rows = [
        (
            v["code"],
            f"{v['observation']} {v['observation_name']}",
            v["verdict"],
            v["confidence_label"] or "-",
            v["review_state"],
            v["created_by"] + (" (agent)" if v["created_by_agent"] else ""),
            len(v["citations"]),
        )
        for v in items
    ]
    return table(
        rows,
        ["CODE", "OBSERVATION", "VERDICT", "CONFIDENCE", "REVIEW STATE", "AUTHOR", "CITATIONS"],
    )


def _render_one(v: dict[str, Any]) -> str:
    head = (
        f"{v['code']}  {v['observation']} {v['observation_name']} is {v['verdict']}\n"
        f"Confidence    {v['confidence_label'] or '-'}\n"
        f"Review State  {v['review_state']}\n"
        f"Author        {v['created_by']}{' (agent)' if v['created_by_agent'] else ''} "
        f"{utc(v['created_at'])}"
    )
    if tags_text(v):
        head += f"\nTags          {tags_text(v)}"
    if not v["citations"]:
        return head
    rows = [
        (
            c["id"],
            c["evidence"] + (" (Restricted)" if c["restricted"] else ""),
            c["stance"],
            c["locator"] or "-",
        )
        for c in v["citations"]
    ]
    return head + "\n\n" + table(rows, ["CITATION", "EVIDENCE", "STANCE", "LOCATOR"])


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    observation: str,
    verdict: Annotated[str, typer.Argument(help="malicious, suspicious, benign or unknown")],
    confidence: Confidence = None,
    cite: Annotated[
        list[str] | None,
        typer.Option(help="Evidence code, or CODE:locator; repeatable, at least one"),
    ] = None,
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Add a Verdict to an Observation. It needs at least one supporting Citation."""
    st = state(ctx)
    if not cite:
        fail("A Verdict needs at least one --cite Evidence code")
    body = {
        "verdict": verdict,
        "confidence": confidence,
        "citations": citations(cite),
    }
    made = st.api.post(f"/incidents/{code}/observations/{observation}/verdicts", body)
    apply_tags(st, f"{_base(code)}/{made['code']}", tag, tag_colour)
    emit(
        st,
        made,
        lambda v: (
            f"Recorded {v['code']}: {v['observation']} is {v['verdict']} ({v['review_state']})"
        ),
    )


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    observation: Annotated[str | None, typer.Option()] = None,
    verdict: Annotated[str | None, typer.Option()] = None,
    review_state: Annotated[str | None, typer.Option(help="proposed, accepted or rejected")] = None,
    filter_: Annotated[
        str | None,
        typer.Option(
            "--filter",
            help="field:value terms (verdict, observation, state, author, tag, category, "
            "highlighted), e.g. 'verdict:malicious -state:rejected tag:c2'",
        ),
    ] = None,
    saved: SavedOption = None,
) -> None:
    """List an Incident's Verdicts."""
    st = state(ctx)
    filter_ = resolve_filter(st, code, "verdicts", filter_, saved)
    params = {
        k: v
        for k, v in {
            "observation": observation,
            "verdict": verdict,
            "review_state": review_state,
            "filter": filter_,
        }.items()
        if v
    }
    emit(st, st.api.get(_base(code), params=params), _render_list)


@app.command()
def show(ctx: typer.Context, code: str, verdict: str) -> None:
    """Show a Verdict with its Citations."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{verdict}"), _render_one)


@app.command()
def delete(ctx: typer.Context, code: str, verdict: str, version: RecordVersion) -> None:
    """Withdraw a Verdict recorded in error; it stays in the audit log."""
    remove_record(state(ctx), f"{_base(code)}/{verdict}", verdict, version)


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    verdict: str,
    evidence: str,
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite an item of Evidence for a Verdict."""
    cite_record(
        state(ctx),
        f"{_base(code)}/{verdict}/citations",
        verdict,
        "evidence",
        evidence,
        stance,
        locator,
        excerpt,
    )


@app.command()
def uncite(
    ctx: typer.Context, code: str, verdict: str, citation_id: str, version: CitationVersion
) -> None:
    """Withdraw a Citation; the last supporting one cannot go."""
    withdraw_citation(
        state(ctx),
        f"{_base(code)}/{verdict}/citations/{citation_id}",
        citation_id,
        version=version,
    )
