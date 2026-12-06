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
    text_or_file_arg,
    withdraw_citation,
)
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="indicators",
    help="Indicators: detection rules built on what the Incident found",
    no_args_is_help=True,
)

Version = Annotated[
    int, typer.Option("--version", help="Version of the record you read (see `show`)")
]
PatternType = Annotated[
    str, typer.Option("--pattern-type", help="stix, pcre, sigma, yara, snort or suricata")
]
BasedOn = Annotated[
    list[str] | None,
    typer.Option("--based-on", help="Observation code the pattern was built from; repeatable"),
]
Indicates = Annotated[
    list[str] | None,
    typer.Option(
        "--indicates",
        help="Threat Actor, Attack Pattern, Intrusion Set, Malware or Tool code; repeatable",
    ),
]
Types = Annotated[
    list[str] | None,
    typer.Option("--type", help="STIX indicator type, e.g. malicious-activity; repeatable"),
]
Phases = Annotated[
    list[str] | None,
    typer.Option("--phase", help="ATT&CK tactic, e.g. command-and-control; repeatable"),
]


def _base(code: str) -> str:
    return incident_path(code, "indicators")


def _links(based_on: list[str] | None, indicates: list[str] | None) -> list[dict[str, str]] | None:
    if based_on is None and indicates is None:
        return None
    return [
        *({"relation": "based-on", "code": c} for c in based_on or []),
        *({"relation": "indicates", "code": c} for c in indicates or []),
    ]


def _window(i: dict[str, Any]) -> str:
    until = i["valid_until"]
    if until is None:
        return "no end"
    return f"{utc(until)} (expired)" if i["expired"] else utc(until)


def _render_list(data: dict[str, Any]) -> str:
    rows = [
        (
            i["code"],
            i["name"],
            i["pattern_type"],
            _window(i),
            i["review_state"],
            i["support"] or "-",
        )
        for i in data["items"]
    ]
    c = data["counts"]
    summary = f"{c['all']} indicators: {c['current']} current, {c['expired']} expired"
    head = ["CODE", "NAME", "TYPE", "VALID UNTIL", "REVIEW", "SUPPORT"]
    return f"{table(rows, head)}\n\n{summary}"


def _render_one(d: dict[str, Any]) -> str:
    i = d["indicator"]
    lines = [f"{i['code']}  {i['pattern_type']}  {i['review_state']}", i["name"]]
    if i["description"]:
        lines.append(i["description"])
    lines.append(f"Pattern      {i['pattern']}")
    lines.append(f"Valid        from {utc(i['valid_from'])} until {_window(i)}")
    if i["indicator_types"]:
        lines.append("Types        " + ", ".join(i["indicator_types"]))
    if i["kill_chain_phases"]:
        lines.append("Phases       " + ", ".join(i["kill_chain_phases"]))
    if i["support"]:
        lines.append(f"Support      {i['support']}")
    for link in i["links"]:
        lines.append(f"{link['relation'].capitalize():<12} {link['code']} {link['name']}")
    lines.append(f"Recorded     {utc(i['recorded_at'])} by {i['author']}")
    lines.append(f"Version      {i['version']}")
    if tags_text(i):
        lines.append(f"Tags         {tags_text(i)}")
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
    pattern: Annotated[str, typer.Argument(help="The rule; @FILE reads it from a file")],
    pattern_type: PatternType = "stix",
    description: Annotated[str, typer.Option()] = "",
    valid_from: Annotated[
        str | None, typer.Option("--valid-from", help="With a timezone; default now")
    ] = None,
    valid_until: Annotated[
        str | None, typer.Option("--valid-until", help="With a timezone, after --valid-from")
    ] = None,
    types: Types = None,
    phases: Phases = None,
    confidence: Confidence = None,
    based_on: BasedOn = None,
    indicates: Indicates = None,
    cite: Annotated[
        list[str] | None, typer.Option(help="Evidence code to cite; repeatable")
    ] = None,
    locator: Locator = "",
    excerpt: Excerpt = "",
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Record an Indicator. The pattern cannot change later; a new rule is a new Indicator."""
    st = state(ctx)
    given: dict[str, Any] = {
        "name": name,
        "pattern": text_or_file_arg(pattern),
        "pattern_type": pattern_type,
        "description": description,
        "valid_from": valid_from,
        "valid_until": valid_until,
        "indicator_types": types,
        "kill_chain_phases": phases,
        "confidence": confidence,
        "links": _links(based_on, indicates),
        "citations": [{"evidence": ev, "locator": locator, "excerpt": excerpt} for ev in cite or []]
        or None,
    }
    body = {k: v for k, v in given.items() if v is not None}
    created = st.api.post(_base(code), body)
    apply_tags(st, f"{_base(code)}/{created['indicator']['code']}", tag, tag_colour)
    emit(
        st,
        created,
        lambda d: f"Recorded {d['indicator']['code']} ({d['indicator']['support']})",
    )


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    pattern_type: Annotated[str | None, typer.Option("--pattern-type")] = None,
    valid: Annotated[str | None, typer.Option(help="current or expired")] = None,
    filter_: Annotated[
        str | None,
        typer.Option(
            "--filter",
            help="field:value terms (pattern_type, valid, state, author, tag, category, "
            "highlighted), e.g. 'valid:current -tag:fp stix'",
        ),
    ] = None,
    saved: SavedOption = None,
) -> None:
    """List an Incident's Indicators with counts."""
    st = state(ctx)
    filter_ = resolve_filter(st, code, "indicators", filter_, saved)
    raw = {"pattern_type": pattern_type, "valid": valid, "filter": filter_}
    params = {k: v for k, v in raw.items() if v}
    emit(st, st.api.get(_base(code), params=params), _render_list)


@app.command()
def show(ctx: typer.Context, code: str, indicator: str) -> None:
    """Show an Indicator, its links and Citations."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{indicator}"), _render_one)


@app.command()
def edit(
    ctx: typer.Context,
    code: str,
    indicator: str,
    version: Version,
    name: Annotated[str | None, typer.Option()] = None,
    description: Annotated[str | None, typer.Option()] = None,
    valid_from: Annotated[str | None, typer.Option("--valid-from", help="With a timezone")] = None,
    valid_until: Annotated[
        str | None, typer.Option("--valid-until", help="With a timezone; empty clears")
    ] = None,
    types: Types = None,
    phases: Phases = None,
    confidence: Confidence = None,
    based_on: BasedOn = None,
    indicates: Indicates = None,
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Change an Indicator. Given --based-on, --indicates, --type or --phase replace their lists.

    --tag only adds."""
    st = state(ctx)
    given: dict[str, Any] = {
        "name": name,
        "description": description,
        "valid_from": valid_from,
        "valid_until": None if valid_until is None else valid_until or None,
        "indicator_types": types,
        "kill_chain_phases": phases,
        "confidence": confidence,
        "links": _links(based_on, indicates),
    }
    body = {
        k: v
        for k, v in given.items()
        if v is not None or (k == "valid_until" and valid_until == "")
    }
    updated = (
        st.api.patch(f"{_base(code)}/{indicator}", {**body, "version": version})
        if body or not tag
        else {"indicator": {"code": indicator}}
    )
    apply_tags(st, f"{_base(code)}/{indicator}", tag, tag_colour)
    emit(st, updated, lambda d: f"Updated {d['indicator']['code']}")


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    indicator: str,
    evidence: str,
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite an item of Evidence for an Indicator."""
    cite_record(
        state(ctx),
        f"{_base(code)}/{indicator}/citations",
        indicator,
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
    indicator: str,
    citation: str,
    version: Annotated[int, typer.Option("--version", help="Citation version (see `show`)")],
) -> None:
    """Withdraw a Citation by its id (see `show`)."""
    withdraw_citation(
        state(ctx), f"{_base(code)}/{indicator}/citations/{citation}", citation, version=version
    )


@app.command()
def delete(ctx: typer.Context, code: str, indicator: str, version: Version) -> None:
    """Remove an Indicator recorded in error; it stays in the audit log."""
    remove_record(state(ctx), f"{_base(code)}/{indicator}", indicator, version=version)
