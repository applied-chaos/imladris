from typing import Annotated, Any

import typer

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
    cite_record,
    incident_path,
    remove_record,
    resolve_filter,
    tags_text,
    withdraw_citation,
)
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="actions",
    help="Courses of Action: what responders did or plan to do, and what it targets",
    no_args_is_help=True,
)

Version = Annotated[
    int, typer.Option("--version", help="Version of the record you read (see `show`)")
]
Mitigates = Annotated[
    list[str] | None,
    typer.Option("--mitigates", help="Exposure, Vulnerability or Attack Pattern code; repeatable"),
]
Remediates = Annotated[
    list[str] | None,
    typer.Option(
        "--remediates", help="Host, User Account, Exposure or Vulnerability code; repeatable"
    ),
]
Status = Annotated[str | None, typer.Option(help="planned, in_progress, done or abandoned")]
Owner = Annotated[str | None, typer.Option(help="Username of an Incident member")]
Due = Annotated[str | None, typer.Option(help="Due date, YYYY-MM-DD")]


def _base(code: str) -> str:
    return incident_path(code, "actions")


def _targets(
    mitigates: list[str] | None, remediates: list[str] | None
) -> list[dict[str, str]] | None:
    if mitigates is None and remediates is None:
        return None
    return [
        *({"relation": "mitigates", "code": c} for c in mitigates or []),
        *({"relation": "remediates", "code": c} for c in remediates or []),
    ]


def _line(a: dict[str, Any]) -> str:
    due = a["due"] or "-"
    return f"{due} (overdue)" if a["overdue"] else due


def _render_list(data: dict[str, Any]) -> str:
    rows = [
        (
            a["code"],
            a["name"],
            a["status"],
            a["owner"] or "-",
            _line(a),
            a["review_state"],
            a["support"] or "-",
        )
        for a in data["items"]
    ]
    c = data["counts"]
    summary = (
        f"{c['all']} actions: {c['planned']} planned, {c['in_progress']} in progress, "
        f"{c['done']} done, {c['abandoned']} abandoned"
    )
    head = ["CODE", "NAME", "STATUS", "OWNER", "DUE", "REVIEW", "SUPPORT"]
    return f"{table(rows, head)}\n\n{summary}"


def _render_one(d: dict[str, Any]) -> str:
    a = d["action"]
    lines = [f"{a['code']}  {a['status']}  {a['review_state']}", a["name"]]
    if a["description"]:
        lines.append(a["description"])
    lines.append(f"Owner        {a['owner'] or '-'}")
    lines.append(f"Due          {_line(a)}")
    if a["done_at"]:
        lines.append(f"Done         {utc(a['done_at'])}")
    if a["support"]:
        lines.append(f"Support      {a['support']}")
    for t in a["targets"]:
        lines.append(f"{t['relation'].capitalize():<12} {t['code']} {t['name']}")
    lines.append(f"Recorded     {utc(a['recorded_at'])} by {a['author']}")
    lines.append(f"Version      {a['version']}")
    if tags_text(a):
        lines.append(f"Tags         {tags_text(a)}")
    if d.get("cited_by"):
        lines.append("Cited by     " + ", ".join(d["cited_by"]))
    rows = [
        (
            c["id"],
            c.get("version", "-"),
            c["evidence"],
            c["stance"],
            c["locator"] or "-",
            c["excerpt"] or "-",
        )
        for c in d.get("citations", [])
    ]
    if rows:
        lines += ["", table(rows, ["ID", "VERSION", "EVIDENCE", "STANCE", "LOCATOR", "EXCERPT"])]
    return "\n".join(lines)


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    name: str,
    description: Annotated[str, typer.Option()] = "",
    status: Status = None,
    owner: Owner = None,
    due: Due = None,
    done_at: Annotated[
        str | None, typer.Option("--done-at", help="When it was done, with a timezone")
    ] = None,
    confidence: Confidence = None,
    mitigates: Mitigates = None,
    remediates: Remediates = None,
    cite: Annotated[
        list[str] | None, typer.Option(help="Evidence code to cite; repeatable")
    ] = None,
    locator: Locator = "",
    excerpt: Excerpt = "",
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Record a Course of Action."""
    st = state(ctx)
    given: dict[str, Any] = {
        "name": name,
        "description": description,
        "status": status,
        "owner": owner,
        "due": due,
        "done_at": done_at,
        "confidence": confidence,
        "targets": _targets(mitigates, remediates),
        "citations": [{"evidence": ev, "locator": locator, "excerpt": excerpt} for ev in cite or []]
        or None,
    }
    body = {k: v for k, v in given.items() if v is not None}
    created = st.api.post(_base(code), body)
    apply_tags(st, f"{_base(code)}/{created['action']['code']}", tag, tag_colour)
    emit(
        st,
        created,
        lambda d: f"Recorded {d['action']['code']} ({d['action']['status']})",
    )


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    status: Status = None,
    owner: Owner = None,
    filter_: Annotated[
        str | None,
        typer.Option(
            "--filter",
            help="field:value terms (status, owner or owner:none, state, author, tag, category, "
            "highlighted), e.g. 'status:done -owner:none isolate'",
        ),
    ] = None,
    saved: SavedOption = None,
) -> None:
    """List an Incident's Courses of Action with counts per status."""
    st = state(ctx)
    filter_ = resolve_filter(st, code, "actions", filter_, saved)
    params = {k: v for k, v in {"status": status, "owner": owner, "filter": filter_}.items() if v}
    emit(st, st.api.get(_base(code), params=params), _render_list)


@app.command()
def show(ctx: typer.Context, code: str, action: str) -> None:
    """Show a Course of Action, its targets and Citations."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{action}"), _render_one)


@app.command()
def edit(
    ctx: typer.Context,
    code: str,
    action: str,
    version: Version,
    name: Annotated[str | None, typer.Option()] = None,
    description: Annotated[str | None, typer.Option()] = None,
    status: Status = None,
    owner: Annotated[str | None, typer.Option(help="Username; empty clears")] = None,
    due: Annotated[str | None, typer.Option(help="YYYY-MM-DD; empty clears")] = None,
    done_at: Annotated[str | None, typer.Option("--done-at", help="With a timezone")] = None,
    confidence: Confidence = None,
    mitigates: Mitigates = None,
    remediates: Remediates = None,
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Change a Course of Action. A --mitigates or --remediates option replaces all targets.

    --tag only adds."""
    st = state(ctx)
    given: dict[str, Any] = {
        "name": name,
        "description": description,
        "status": status,
        "owner": None if owner is None else owner or None,
        "due": None if due is None else due or None,
        "done_at": done_at,
        "confidence": confidence,
        "targets": _targets(mitigates, remediates),
    }
    cleared = {k for k, raw in (("owner", owner), ("due", due)) if raw == ""}
    body = {k: v for k, v in given.items() if v is not None or k in cleared}
    updated = (
        st.api.patch(f"{_base(code)}/{action}", {**body, "version": version})
        if body or not tag
        else {"action": {"code": action}}
    )
    apply_tags(st, f"{_base(code)}/{action}", tag, tag_colour)
    emit(st, updated, lambda d: f"Updated {d['action']['code']}")


@app.command()
def done(
    ctx: typer.Context,
    code: str,
    action: str,
    version: Version,
    at: Annotated[
        str | None, typer.Option("--at", help="When it was done, with a timezone; default now")
    ] = None,
) -> None:
    """Mark a Course of Action done. It stays Unsupported until it cites Evidence of the act."""
    st = state(ctx)
    body: dict[str, Any] = {"status": "done", "version": version}
    if at:
        body["done_at"] = at
    emit(
        st,
        st.api.patch(f"{_base(code)}/{action}", body),
        lambda d: f"{d['action']['code']} is done ({d['action']['support'] or 'no Support state'})",
    )


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    action: str,
    evidence: str,
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite an item of Evidence for a Course of Action."""
    cite_record(
        state(ctx),
        f"{_base(code)}/{action}/citations",
        action,
        "evidence",
        evidence,
        stance,
        locator,
        excerpt,
    )


@app.command()
def uncite(
    ctx: typer.Context,
    code: str,
    action: str,
    citation: str,
    version: Annotated[int, typer.Option("--version", help="Citation version (see `show`)")],
) -> None:
    """Withdraw a Citation by its id (see `show`)."""
    withdraw_citation(
        state(ctx), f"{_base(code)}/{action}/citations/{citation}", citation, version=version
    )


@app.command()
def delete(ctx: typer.Context, code: str, action: str, version: Version) -> None:
    """Remove a Course of Action recorded in error; it stays in the audit log."""
    remove_record(state(ctx), f"{_base(code)}/{action}", action, version=version)
