from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.commands.timeline import (
    Accounts,
    Bases,
    Facts,
    From,
    Hosts,
    Kinds,
    States,
    To,
    _query,
    build_filter,
)
from imladris.cli.options import (
    CategoryName,
    Excerpt,
    Locator,
    NoCategory,
    SavedOption,
    Stance,
    StanceOption,
    TagColour,
    TagNames,
    apply_tags,
    category_change,
    cite_record,
    incident_path,
    resolve_filter,
    text_or_file_arg,
    withdraw_citation,
)
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="events",
    help="Events: what happened and when, with honest time precision, citing Evidence",
    no_args_is_help=True,
)

Time = Annotated[
    str, typer.Argument(help="When it happened, with a timezone, e.g. 2026-11-28T02:25:48Z")
]
Link = Annotated[
    list[str] | None, typer.Option("--observation", help="Observation code; repeatable")
]
Actors = Annotated[
    list[str] | None, typer.Option("--threat-actor", help="Threat Actor code; repeatable")
]
Patterns = Annotated[
    list[str] | None, typer.Option("--attack-pattern", help="Attack Pattern; repeatable")
]
Software = Annotated[
    list[str] | None,
    typer.Option("--software", help="Malware or Tool (REF- code or S-id); repeatable"),
]
Version = Annotated[
    int, typer.Option("--version", help="Version of the record you read (see `show`)")
]
Actor = Annotated[
    str | None, typer.Option("--actor", help="Who acted: attacker, responder, other or unknown")
]
Basis = Annotated[
    str | None,
    typer.Option(help="How it is known: measured, inferred, assumed, owner-stated or unresolved"),
]
Confidence = Annotated[int | None, typer.Option(min=0, max=100, help="0 to 100")]
Sources = Annotated[
    list[str] | None,
    typer.Option("--source", help="Observation code linked as the source; repeatable"),
]
Targets = Annotated[
    list[str] | None,
    typer.Option("--target", help="Observation code linked as the target; repeatable"),
]


def _base(code: str) -> str:
    return incident_path(code, "events")


def _time_range(e: dict[str, Any]) -> str:
    start = utc(e["time"])
    return f"{start} to {utc(e['end_time'])}" if e["end_time"] else start


def _render_one(e: dict[str, Any]) -> str:
    lines = [
        f"{e['code']}  {e['kind']}  {e['review_state']}",
        e["title"],
        *([e["description"]] if e["description"] else []),
        f"Time         {_time_range(e)} ({e['precision']})",
    ]
    if e["skew"]:
        lines.append(
            f"Clock Skew   {e['skew']['label']} on {e['skew']['host']['code']}, "
            f"recorded as {utc(e['recorded_time'])}"
        )
    if e["original_timestamp"]:
        lines.append(f"Original     {e['original_timestamp']} ({e['source_zone']})")
    facts = [
        f"actor {e['actor_side']}" if e.get("actor_side") else "",
        f"basis {e['basis']}" if e.get("basis") else "",
        f"confidence {e['confidence']}" if e.get("confidence") is not None else "",
    ]
    if any(facts):
        lines.append("Known        " + ", ".join(f for f in facts if f))
    if e.get("category"):
        retired = " (retired)" if e.get("category_retired") else ""
        lines.append(f"Category     {e['category']}{retired}")
    if e.get("tags"):
        lines.append("Tags         " + ", ".join(t["name"] for t in e["tags"]))
    if e["observations"]:
        lines.append(
            "Observations " + ", ".join(f"{o['code']} {o['name']}" for o in e["observations"])
        )
    for role in ("sources", "targets"):
        if e.get(role):
            label = "Sources" if role == "sources" else "Targets"
            lines.append(f"{label:<12} " + ", ".join(f"{o['code']} {o['name']}" for o in e[role]))
    if e["threat_actors"]:
        lines.append("Threat Actors " + ", ".join(e["threat_actors"]))
    if e.get("attack_patterns"):
        lines.append("Attack Patterns " + ", ".join(e["attack_patterns"]))
    if e.get("software"):
        lines.append("Software " + ", ".join(e["software"]))
    lines.append(f"Recorded     {utc(e['recorded_at'])} by {e['author']}")
    if "version" in e:
        lines.append(f"Version      {e['version']}")
    if e.get("cited_by"):
        lines.append("Cited by     " + ", ".join(e["cited_by"]))
    if e["uncited"]:
        lines.append("No Evidence cited")
    rows = [
        (
            c["id"],
            c.get("version", "-"),
            c["evidence"],
            c["stance"],
            c["locator"] or "-",
            c["excerpt"] or "-",
        )
        for c in e.get("citations", [])
    ]
    if rows:
        lines += ["", table(rows, ["ID", "VERSION", "EVIDENCE", "STANCE", "LOCATOR", "EXCERPT"])]
    return "\n".join(lines)


def _render_list(page: dict[str, Any]) -> str:
    rows = [
        (
            e["code"],
            utc(e["time"]),
            e["kind"],
            e.get("actor_side") or "-",
            e.get("basis") or "-",
            e["review_state"],
            e["title"],
            ", ".join(h["name"] for h in e["hosts"]) or "-",
            str(e["citation_count"]) if e["citation_count"] else "none",
        )
        for e in page["events"]
    ]
    first = page["offset"] + 1 if rows else 0
    head = (
        f"{first}-{page['offset'] + len(rows)} of {page['matched']} matching Events "
        f"({page['total']} in the Incident)"
    )
    return (
        head
        + "\n"
        + table(
            rows, ["EVENT", "TIME", "KIND", "ACTOR", "BASIS", "REVIEW", "TITLE", "HOSTS", "CITES"]
        )
    )


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    filter_: Annotated[
        str | None,
        typer.Option(
            "--filter",
            help="field:value terms (state, kind, host, account, observation, from, to, time, "
            "threat_actor, attack_pattern, author, cited, tag, category, highlighted, actor, "
            "basis, confidence, source, target, facts), "
            "e.g. 'kind:network -state:rejected host:HO-001 \"web 01\"'",
        ),
    ] = None,
    review_state: States = None,
    host: Hosts = None,
    user_account: Accounts = None,
    time_from: From = None,
    time_to: To = None,
    kind: Kinds = None,
    text: Annotated[str | None, typer.Option(help="Substring of title or description")] = None,
    threat_actor: Annotated[str | None, typer.Option(help="Threat Actor code or name")] = None,
    attack_pattern: Annotated[str | None, typer.Option(help="Substring of an ATT&CK id")] = None,
    author: Annotated[str | None, typer.Option()] = None,
    citations: Annotated[str | None, typer.Option(help="all, cites or without")] = None,
    actor_side: Annotated[
        list[str] | None,
        typer.Option("--actor", help="attacker, responder, other or unknown; repeatable"),
    ] = None,
    basis: Bases = None,
    facts: Facts = False,
    limit: Annotated[int, typer.Option(min=1, max=500, help="Events per page")] = 50,
    offset: Annotated[int, typer.Option(min=0, help="Events to skip")] = 0,
    saved: SavedOption = None,
) -> None:
    """List Events in skew-applied time order, as the Timeline matches them.

    The named options are shorthands for terms of --filter; both narrow the
    same Timeline query. With --json the output is {total, matched, offset,
    limit, events: [Event, ...]}: total counts the Incident's Events, matched
    those passing the filters, and events is the requested page of them.
    """
    st = state(ctx)
    flt = build_filter(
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
        actor_side,
        basis,
        facts,
    )
    params = _query(flt, None)
    grammar = resolve_filter(st, code, "timeline", filter_, saved)
    if grammar:
        params["filter"] = grammar
    params |= {"limit": limit, "offset": offset}
    tl = st.api.get(incident_path(code, "timeline"), params=params)
    page = {
        "total": tl["total"],
        "matched": tl["matched"],
        "offset": offset,
        "limit": limit,
        "events": tl["events"],
    }
    emit(st, page, _render_list)


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    time: Time,
    title: Annotated[str, typer.Option(help="One line, plain text, up to 200 characters")],
    description: Annotated[
        str | None, typer.Option(help="Markdown detail; @FILE reads it from a file")
    ] = None,
    end: Annotated[
        str | None, typer.Option("--end", help="End of a range, with a timezone")
    ] = None,
    precision: Annotated[str, typer.Option(help="second, minute, hour or day")] = "second",
    kind: Annotated[
        str, typer.Option(help="authentication, execution, network, file or other")
    ] = "other",
    original: Annotated[str, typer.Option(help="Timestamp as it appears in the source")] = "",
    zone: Annotated[str, typer.Option(help="Source zone: UTC, +02:00 or an IANA name")] = "UTC",
    observation: Link = None,
    threat_actor: Actors = None,
    attack_pattern: Patterns = None,
    software: Software = None,
    source: Sources = None,
    target: Targets = None,
    actor: Actor = None,
    basis: Basis = None,
    confidence: Confidence = None,
    cite: Annotated[
        list[str] | None, typer.Option(help="Evidence code to cite; repeatable")
    ] = None,
    locator: Annotated[str, typer.Option(help="Line range, offset or record id")] = "",
    excerpt: Annotated[str, typer.Option(help="Quoted text from the Evidence")] = "",
    category: CategoryName = None,
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Record an Event."""
    st = state(ctx)
    body = {
        "time": time,
        "end_time": end,
        "title": title,
        "precision": precision,
        "kind": kind,
        "original_timestamp": original,
        "source_zone": zone,
        "observations": observation or [],
        "threat_actors": threat_actor or [],
        "attack_patterns": attack_pattern or [],
        "software": software or [],
        "sources": source or [],
        "targets": target or [],
        **{
            k: v
            for k, v in {"actor_side": actor, "basis": basis, "confidence": confidence}.items()
            if v is not None
        },
        **category_change(category, False),
        "citations": [
            {"evidence": ev, "locator": locator, "excerpt": excerpt} for ev in cite or []
        ],
    }
    if description is not None:
        body["description"] = text_or_file_arg(description)
    created = st.api.post(_base(code), body)
    apply_tags(st, f"{_base(code)}/{created['code']}", tag, tag_colour)
    emit(st, created, lambda e: f"Recorded {e['code']} at {_time_range(e)}")


@app.command()
def show(ctx: typer.Context, code: str, event: str) -> None:
    """Show an Event, its Clock Skew and Citations."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{event}"), _render_one)


@app.command()
def edit(
    ctx: typer.Context,
    code: str,
    event: str,
    version: Version,
    title: Annotated[str | None, typer.Option(help="One line, plain text")] = None,
    description: Annotated[
        str | None, typer.Option(help="Markdown detail; @FILE reads it from a file")
    ] = None,
    time: Annotated[str | None, typer.Option(help="With a timezone")] = None,
    end: Annotated[str | None, typer.Option("--end", help="With a timezone")] = None,
    precision: Annotated[str | None, typer.Option()] = None,
    kind: Annotated[str | None, typer.Option()] = None,
    original: Annotated[str | None, typer.Option()] = None,
    zone: Annotated[str | None, typer.Option()] = None,
    observation: Link = None,
    threat_actor: Actors = None,
    attack_pattern: Patterns = None,
    software: Software = None,
    source: Sources = None,
    target: Targets = None,
    actor: Actor = None,
    basis: Basis = None,
    confidence: Confidence = None,
    no_confidence: Annotated[
        bool, typer.Option("--no-confidence", help="Clear the Confidence")
    ] = False,
    category: CategoryName = None,
    no_category: NoCategory = False,
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Change an Event. Giving a link option replaces that list; --tag only adds.

    An Observation takes one role per Event: naming it in --source or --target
    moves it out of the list it was in.
    """
    st = state(ctx)
    if confidence is not None and no_confidence:
        fail("Give --confidence or --no-confidence, not both")
    given = {
        "title": title,
        "description": None if description is None else text_or_file_arg(description),
        "time": time,
        "end_time": end,
        "precision": precision,
        "kind": kind,
        "original_timestamp": original,
        "source_zone": zone,
        "observations": observation,
        "threat_actors": threat_actor,
        "attack_patterns": attack_pattern,
        "software": software,
        "sources": source,
        "targets": target,
        "actor_side": actor,
        "basis": basis,
        "confidence": confidence,
    }
    body = {
        **{k: v for k, v in given.items() if v is not None},
        **({"confidence": None} if no_confidence else {}),
        **category_change(category, no_category),
    }
    updated = st.api.patch(f"{_base(code)}/{event}", {**body, "version": version})
    apply_tags(st, f"{_base(code)}/{event}", tag, tag_colour)
    emit(st, updated, lambda e: f"Updated {e['code']}")


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    event: str,
    evidence: str,
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite an item of Evidence for an Event."""
    cite_record(
        state(ctx),
        f"{_base(code)}/{event}/citations",
        event,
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
    event: str,
    citation: str,
    version: Annotated[int, typer.Option("--version", help="Citation version (see `show`)")],
) -> None:
    """Withdraw a Citation by its id (see `show`)."""
    withdraw_citation(
        state(ctx), f"{_base(code)}/{event}/citations/{citation}", citation, version=version
    )


@app.command()
def delete(ctx: typer.Context, code: str, event: str, version: Version) -> None:
    """Remove an Event recorded in error; it stays in the audit log."""
    st = state(ctx)
    st.api.delete(f"{_base(code)}/{event}", params={"version": version})
    emit(st, {"deleted": event}, lambda _: f"Removed {event}")
