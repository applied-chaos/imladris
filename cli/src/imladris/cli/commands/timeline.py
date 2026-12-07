import hashlib
import time
from collections.abc import Callable
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.options import incident_path
from imladris.cli.output import State, emit, state, table, utc

app = typer.Typer(
    name="timeline",
    help="Timeline: Events in skew-applied time order, filtered. Read-only; export it.",
    no_args_is_help=True,
)
filters_app = typer.Typer(
    name="filters", help="Saved filters with their column sets", no_args_is_help=True
)
app.add_typer(filters_app)

States = Annotated[
    list[str] | None,
    typer.Option("--review-state", help="proposed, accepted, rejected; repeatable"),
]
Kinds = Annotated[
    list[str] | None,
    typer.Option("--kind", help="Event kind, e.g. authentication or network; repeatable"),
]
Hosts = Annotated[list[str] | None, typer.Option("--host", help="Host code; repeatable")]
Accounts = Annotated[
    list[str] | None, typer.Option("--user-account", help="User Account code; repeatable")
]
From = Annotated[str | None, typer.Option("--from", help="UTC time with a timezone, skew applied")]
To = Annotated[str | None, typer.Option("--to", help="UTC time with a timezone, skew applied")]
Columns = Annotated[
    str | None, typer.Option("--columns", help="Comma-separated, in order. Time is always first")
]
Saved = Annotated[str | None, typer.Option("--saved", help="Start from a saved filter by name")]
Actors = Annotated[
    list[str] | None,
    typer.Option(
        "--actor", help="attacker, responder, other or unknown (also matches none); repeatable"
    ),
]
Bases = Annotated[
    list[str] | None,
    typer.Option(
        "--basis", help="measured, inferred, assumed, owner-stated or unresolved; repeatable"
    ),
]
Facts = Annotated[
    bool, typer.Option("--facts", help="Facts only: Basis measured and Review State accepted")
]
Grammar = Annotated[
    str | None,
    typer.Option(
        "--filter",
        help="field:value terms (state, kind, host, account, observation, from, to, time, "
        "threat_actor, attack_pattern, author, cited, tag, category, highlighted, actor, "
        "basis, confidence, source, target, facts), e.g. 'actor:attacker basis:measured "
        "confidence:>=70 source:IP-001'",
    ),
]


def _base(code: str) -> str:
    return incident_path(code, "timeline")


def build_filter(
    review_state: list[str] | None,
    host: list[str] | None,
    user_account: list[str] | None,
    time_from: str | None,
    time_to: str | None,
    kind: list[str] | None,
    text: str | None,
    threat_actor: str | None,
    attack_pattern: str | None,
    author: str | None,
    citations: str | None,
    actor: list[str] | None = None,
    basis: list[str] | None = None,
    facts: bool = False,
    grammar: str | None = None,
) -> dict[str, Any]:
    given = {
        "review_state": review_state,
        "host": host,
        "user_account": user_account,
        "time_from": time_from,
        "time_to": time_to,
        "kind": kind,
        "text": text,
        "threat_actor": threat_actor,
        "attack_pattern": attack_pattern,
        "author": author,
        "citations": citations,
        "actor_side": actor,
        "basis": basis,
        "facts": True if facts else None,
        "filter": grammar,
    }
    return {k: v for k, v in given.items() if v is not None}


POLL_SECONDS = 1.0


def _await_export(st: State, code: str, job: dict[str, Any], timeout: int) -> dict[str, Any]:
    deadline = time.monotonic() + timeout
    while job["status"] in ("queued", "running"):
        if time.monotonic() >= deadline:
            fail(f"Export {job['id']} is still {job['status']}; see `timeline exports {code}`")
        time.sleep(POLL_SECONDS)
        job = st.api.get(f"{_base(code)}/exports/{job['id']}")
    if job["status"] == "failed":
        fail(f"Export failed: {job['error']}")
    return job


def _saved(st: State, code: str, name: str) -> dict[str, Any]:
    for item in st.api.get(f"{_base(code)}/filters"):
        if item["name"].lower() == name.lower():
            found: dict[str, Any] = item
            return found
    fail(f"No saved filter named {name!r}")


def _resolve(
    st: State, code: str, saved: str | None, flt: dict[str, Any], columns: str | None
) -> tuple[dict[str, Any], list[str] | None]:
    base: dict[str, Any] = {}
    cols: list[str] | None = None
    if saved:
        found = _saved(st, code, saved)
        base, cols = dict(found["filters"]), list(found["columns"])
    if columns:
        cols = [c.strip() for c in columns.split(",") if c.strip()]
    return {**base, **flt}, cols


_PARAM_NAMES = {"time_from": "from", "time_to": "to"}


def _query(flt: dict[str, Any], cols: list[str] | None) -> dict[str, Any]:
    params = {
        _PARAM_NAMES.get(k, k): (int(v) if isinstance(v, bool) else v)
        for k, v in flt.items()
        if v not in (None, "", [], False)
    }
    if cols:
        params["columns"] = cols
    return params


def _time_cell(e: dict[str, Any]) -> str:
    skew = f" ({e['skew']['label']})" if e["skew"] else ""
    return f"{utc(e['time'])}{skew}"


def _names(key: str) -> Callable[[dict[str, Any]], str]:
    return lambda e: ", ".join(r["name"] for r in e[f"{key}s"])


def _plain(key: str) -> Callable[[dict[str, Any]], str]:
    return lambda e: str(e[key])


_CELLS: dict[str, Callable[[dict[str, Any]], str]] = {
    "time": _time_cell,
    "precision": _plain("precision"),
    "author": _plain("author"),
    "review_state": _plain("review_state"),
    "event": _plain("code"),
    "title": _plain("title"),
    "description": _plain("description"),
    "host": _names("host"),
    "user_account": _names("user_account"),
    "threat_actor": lambda e: ", ".join(e["threat_actors"]),
    "attack_pattern": lambda e: ", ".join(e["attack_patterns"]),
    "actor_side": lambda e: e.get("actor_side") or "",
    "basis": lambda e: e.get("basis") or "",
    "confidence": lambda e: "" if e.get("confidence") is None else str(e["confidence"]),
    "source": lambda e: ", ".join(r["name"] for r in e.get("sources", [])),
    "target": lambda e: ", ".join(r["name"] for r in e.get("targets", [])),
    "category": lambda e: e.get("category") or "",
    "tags": lambda e: ", ".join(t["name"] for t in e.get("tags", [])),
    "recorded_at": lambda e: utc(e["recorded_at"]),
    "citations": lambda e: str(e["citation_count"]) if e["citation_count"] else "no Evidence",
}


def _cell(e: dict[str, Any], key: str) -> str:
    return _CELLS[key](e) if key in _CELLS else ""


def _render(tl: dict[str, Any]) -> str:
    keys = [c["key"] for c in tl["columns"]]
    rows = [[_cell(e, k) for k in keys] for e in tl["events"]]
    head = f"{tl['matched']} of {tl['total']} Events, {tl['uncited']} without Evidence"
    return head + "\n" + table(rows, [c["label"] for c in tl["columns"]])


@app.command()
def show(
    ctx: typer.Context,
    code: str,
    review_state: States = None,
    host: Hosts = None,
    user_account: Accounts = None,
    time_from: From = None,
    time_to: To = None,
    kind: Kinds = None,
    text: Annotated[str | None, typer.Option()] = None,
    threat_actor: Annotated[str | None, typer.Option()] = None,
    attack_pattern: Annotated[str | None, typer.Option()] = None,
    author: Annotated[str | None, typer.Option()] = None,
    citations: Annotated[str | None, typer.Option(help="all, cites or without")] = None,
    actor: Actors = None,
    basis: Bases = None,
    facts: Facts = False,
    grammar: Grammar = None,
    columns: Columns = None,
    saved: Saved = None,
) -> None:
    """Show the Timeline."""
    st = state(ctx)
    flt, cols = _resolve(
        st,
        code,
        saved,
        build_filter(
            review_state,
            host,
            user_account,
            time_from,
            time_to,
            kind,
            text,
            threat_actor,
            attack_pattern,
            author,
            citations,
            actor,
            basis,
            facts,
            grammar,
        ),
        columns,
    )
    emit(st, st.api.get(_base(code), params=_query(flt, cols)), _render)


@app.command()
def export(
    ctx: typer.Context,
    code: str,
    format_: Annotated[str, typer.Option("--format", help="pdf, csv, json or stix")],
    output: Annotated[
        Path | None, typer.Option(help="File to write (default: ./<code>-timeline.<ext>)")
    ] = None,
    review_state: States = None,
    host: Hosts = None,
    user_account: Accounts = None,
    time_from: From = None,
    time_to: To = None,
    kind: Kinds = None,
    text: Annotated[str | None, typer.Option()] = None,
    threat_actor: Annotated[str | None, typer.Option()] = None,
    attack_pattern: Annotated[str | None, typer.Option()] = None,
    author: Annotated[str | None, typer.Option()] = None,
    citations: Annotated[str | None, typer.Option(help="all, cites or without")] = None,
    actor: Actors = None,
    basis: Bases = None,
    facts: Facts = False,
    grammar: Grammar = None,
    columns: Columns = None,
    saved: Saved = None,
    original: Annotated[
        bool, typer.Option("--original", help="Include original timestamps")
    ] = False,
    no_citations: Annotated[
        bool, typer.Option("--no-citations", help="Count only, no Evidence codes")
    ] = False,
    no_proposed: Annotated[
        bool, typer.Option("--no-proposed", help="Leave out proposed Events")
    ] = False,
    ceiling: Annotated[
        str | None,
        typer.Option(help="Export Ceiling, a TLP (default: the Incident's default TLP)"),
    ] = None,
    timeout: Annotated[int, typer.Option(help="Seconds to wait for the export job")] = 600,
) -> None:
    """Export with the filter and columns given: the server renders it in the background and the
    file is downloaded when it is ready. Records above the Export Ceiling and Restricted Evidence
    are left out."""
    st = state(ctx)
    flt, cols = _resolve(
        st,
        code,
        saved,
        build_filter(
            review_state,
            host,
            user_account,
            time_from,
            time_to,
            kind,
            text,
            threat_actor,
            attack_pattern,
            author,
            citations,
            actor,
            basis,
            facts,
            grammar,
        ),
        columns,
    )
    body: dict[str, Any] = {
        "format": format_,
        "filters": flt,
        "include_original": original,
        "include_citations": not no_citations,
        "include_proposed": not no_proposed,
    }
    if ceiling is not None:
        body["ceiling"] = ceiling
    if cols:
        body["columns"] = cols
    job = _await_export(st, code, st.api.post(f"{_base(code)}/exports", body), timeout)
    content = st.api.download(f"{_base(code)}/exports/{job['id']}/download")
    digest = hashlib.sha256(content).hexdigest()
    if digest != job["sha256"]:
        fail(f"The downloaded file does not match the recorded SHA-256 {job['sha256']}")
    target = output or Path(f"{code}-timeline.{'json' if format_ == 'stix' else format_}")
    target.write_bytes(content)
    left_out = job.get("omitted_above_ceiling") or 0
    if left_out and not st.as_json:
        typer.echo(f"{left_out} records left out above the Export Ceiling", err=True)
    if st.as_json:
        typer.echo(f'{{"path": "{target}", "sha256": "{digest}", "size_bytes": {len(content)}}}')
    else:
        typer.echo(f"Wrote {target} (sha256 {digest})")


@app.command()
def exports(ctx: typer.Context, code: str) -> None:
    """List past exports, newest first."""
    st = state(ctx)

    def render(items: list[dict[str, Any]]) -> str:
        rows = [
            (
                x["format"],
                x["status"],
                "-" if x["event_count"] is None else x["event_count"],
                utc(x["requested_at"]),
                x["exported_by"],
                x["sha256"] or "-",
            )
            for x in items
        ]
        return table(rows, ["FORMAT", "STATUS", "EVENTS", "WHEN", "BY", "SHA256"])

    emit(st, st.api.get(f"{_base(code)}/exports"), render)


@filters_app.command("list")
def filters_list(ctx: typer.Context, code: str) -> None:
    """List saved filters."""
    st = state(ctx)

    def render(items: list[dict[str, Any]]) -> str:
        rows = [
            (f["name"], f.get("version", "-"), ", ".join(f["columns"]), f["saved_by"])
            for f in items
        ]
        return table(rows, ["NAME", "VERSION", "COLUMNS", "BY"])

    emit(st, st.api.get(f"{_base(code)}/filters"), render)


@filters_app.command("save")
def filters_save(
    ctx: typer.Context,
    code: str,
    name: str,
    review_state: States = None,
    host: Hosts = None,
    user_account: Accounts = None,
    time_from: From = None,
    time_to: To = None,
    kind: Kinds = None,
    text: Annotated[str | None, typer.Option()] = None,
    threat_actor: Annotated[str | None, typer.Option()] = None,
    attack_pattern: Annotated[str | None, typer.Option()] = None,
    author: Annotated[str | None, typer.Option()] = None,
    citations: Annotated[str | None, typer.Option(help="all, cites or without")] = None,
    actor: Actors = None,
    basis: Bases = None,
    facts: Facts = False,
    grammar: Grammar = None,
    columns: Columns = None,
) -> None:
    """Save the filters and column set under a name."""
    st = state(ctx)
    body: dict[str, Any] = {
        "name": name,
        "filters": build_filter(
            review_state,
            host,
            user_account,
            time_from,
            time_to,
            kind,
            text,
            threat_actor,
            attack_pattern,
            author,
            citations,
            actor,
            basis,
            facts,
            grammar,
        ),
    }
    if columns:
        body["columns"] = [c.strip() for c in columns.split(",") if c.strip()]
    emit(st, st.api.post(f"{_base(code)}/filters", body), lambda f: f"Saved filter {f['name']}")


@filters_app.command("update")
def filters_update(
    ctx: typer.Context,
    code: str,
    name: str,
    version: Annotated[
        int, typer.Option("--version", help="Version of the saved filter (see `list`)")
    ],
    new_name: Annotated[str | None, typer.Option(help="Rename it")] = None,
    review_state: States = None,
    host: Hosts = None,
    user_account: Accounts = None,
    time_from: From = None,
    time_to: To = None,
    kind: Kinds = None,
    text: Annotated[str | None, typer.Option()] = None,
    threat_actor: Annotated[str | None, typer.Option()] = None,
    attack_pattern: Annotated[str | None, typer.Option()] = None,
    author: Annotated[str | None, typer.Option()] = None,
    citations: Annotated[str | None, typer.Option(help="all, cites or without")] = None,
    actor: Actors = None,
    basis: Bases = None,
    facts: Facts = False,
    grammar: Grammar = None,
    columns: Columns = None,
) -> None:
    """Replace a saved filter's filters and columns (and name) with those given."""
    st = state(ctx)
    found = _saved(st, code, name)
    body: dict[str, Any] = {
        "name": new_name or found["name"],
        "version": version,
        "filters": build_filter(
            review_state,
            host,
            user_account,
            time_from,
            time_to,
            kind,
            text,
            threat_actor,
            attack_pattern,
            author,
            citations,
            actor,
            basis,
            facts,
            grammar,
        ),
    }
    if columns:
        body["columns"] = [c.strip() for c in columns.split(",") if c.strip()]
    emit(
        st,
        st.api.put(f"{_base(code)}/filters/{found['id']}", body),
        lambda f: f"Updated filter {f['name']}",
    )


@filters_app.command("delete")
def filters_delete(
    ctx: typer.Context,
    code: str,
    name: str,
    version: Annotated[
        int | None,
        typer.Option("--version", help="Version of the saved filter (default: as listed now)"),
    ] = None,
) -> None:
    """Delete a saved filter."""
    st = state(ctx)
    found = _saved(st, code, name)
    current = found.get("version") if version is None else version
    st.api.delete(
        f"{_base(code)}/filters/{found['id']}",
        **({} if current is None else {"params": {"version": current}}),
    )
    typer.echo(f"Deleted saved filter {found['name']}")
