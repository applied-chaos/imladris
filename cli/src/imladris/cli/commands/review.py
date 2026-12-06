from typing import Annotated, Any

import typer

from imladris.cli.options import SavedOption, resolve_filter
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="review",
    help="Review proposed claims: accept or reject what Agents propose",
    no_args_is_help=True,
)

Reason = Annotated[str, typer.Option(help="Why; required to reject")]


def _support(c: dict[str, Any]) -> str:
    return "n/a" if c["support"] is None else f"{c['counted_links']} {c['support']}"


def _render_list(data: dict[str, Any]) -> str:
    rows = [
        (
            c["code"],
            c["kind"],
            c["claim"],
            c["author"],
            _support(c),
            c["confidence_label"] or "-",
            utc(c["proposed_at"]),
        )
        for c in data["items"]
    ]
    head = ["CODE", "KIND", "CLAIM", "AUTHOR", "SUPPORT", "CONFIDENCE", "PROPOSED"]
    return f"{table(rows, head)}\n\n{data['counts']['all']} proposed"


def _render_claim(c: dict[str, Any]) -> str:
    lines = [
        f"{c['code']}  {c['kind']}  {c['review_state']}",
        c["claim"],
        f"Author: {c['author']}  Support: {_support(c)}",
    ]
    if c["reviewed_by"]:
        lines.append(f"Reviewed by {c['reviewed_by']}: {c['reason']}")
    for cite in c["citations"]:
        lines.append(f"  {cite['stance']:<8} {cite['code']}  {cite['label']}")
    if c["relied_on_by"]:
        lines.append("Relied on by: " + ", ".join(f["code"] for f in c["relied_on_by"]))
    return "\n".join(lines)


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    kind: Annotated[
        str | None,
        typer.Option(
            help="finding, relationship, event, verdict, reference_link, observation or clock_skew"
        ),
    ] = None,
    agent: Annotated[str | None, typer.Option(help="Only this Agent's claims")] = None,
    import_code: Annotated[
        str | None, typer.Option("--import", help="Only claims this Import created, e.g. IM-001")
    ] = None,
    filter_: Annotated[
        str | None,
        typer.Option(
            "--filter",
            help="field:value terms (kind, agent, author, import, state, tag, category, "
            "highlighted), e.g. 'kind:finding -agent:agent tag:urgent'; counts ignore it",
        ),
    ] = None,
    saved: SavedOption = None,
) -> None:
    """List proposed claims awaiting review."""
    st = state(ctx)
    filter_ = resolve_filter(st, code, "review", filter_, saved)
    raw = {"kind": kind, "agent": agent, "import": import_code, "filter": filter_}
    params = {k: v for k, v in raw.items() if v}
    emit(st, st.api.get(f"/incidents/{code}/review", params=params), _render_list)


@app.command()
def show(ctx: typer.Context, code: str, claim: str) -> None:
    """Show a claim, its Citations and the Findings that rely on it."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{code}/review/{claim}"), _render_claim)


@app.command()
def accept(
    ctx: typer.Context,
    code: str,
    claims: Annotated[list[str], typer.Argument(help="Claim codes, e.g. FD-004 RL-041")],
    reason: Annotated[str, typer.Option(help="Optional note")] = "",
) -> None:
    """Accept proposed claims (Analyst or Lead); several at once need every one Supported."""
    st = state(ctx)
    base = f"/incidents/{code}/review"
    if len(claims) == 1:
        emit(st, st.api.post(f"{base}/{claims[0]}/accept", {"reason": reason}), _render_claim)
        return
    done = st.api.post(f"{base}/accept", {"codes": claims})
    emit(st, done, lambda items: "Accepted " + ", ".join(i["code"] for i in items))


@app.command()
def reject(ctx: typer.Context, code: str, claim: str, reason: Reason) -> None:
    """Reject a claim (Analyst or Lead). Findings relying on it become Unsupported."""
    st = state(ctx)
    emit(
        st,
        st.api.post(f"/incidents/{code}/review/{claim}/reject", {"reason": reason}),
        _render_claim,
    )
