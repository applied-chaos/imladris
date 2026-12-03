from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="reference-data",
    help="Reference Data shared across Incidents: Threat Actors, Intrusion Sets, "
    "Attack Patterns and Vulnerabilities",
    no_args_is_help=True,
)

Aliases = Annotated[list[str] | None, typer.Option("--alias", help="Alias; repeatable")]
Motivation = Annotated[str | None, typer.Option(help="Motivation, e.g. Financial")]
Description = Annotated[str | None, typer.Option(help="Description")]


def _attributes(
    aliases: list[str] | None,
    motivation: str | None,
    tactics: list[str] | None,
    platforms: list[str] | None,
    cvss: float | None,
    published: str | None,
) -> dict[str, Any]:
    given = {
        "aliases": aliases,
        "motivation": motivation,
        "tactics": tactics,
        "platforms": platforms,
        "cvss_score": cvss,
        "published": published,
    }
    return {k: v for k, v in given.items() if v is not None}


def _render_list(data: dict[str, Any]) -> str:
    rows = [
        (
            i["code"],
            i["external_id"] or "-",
            i["name"],
            i["attack_patterns"],
            i["incidents"],
            utc(i["updated_at"]),
        )
        for i in data["items"]
    ]
    text = table(rows, ["CODE", "ID", "NAME", "ATTACK PATTERNS", "INCIDENTS", "UPDATED"])
    sync = data["last_sync"]
    note = f"\n\n{data['total']} item(s)"
    if sync:
        note += f"; last synced from {sync['source']} {utc(sync['at'])}"
    return text + note


def _related(items: list[dict[str, Any]]) -> str:
    return ", ".join(f"{r['external_id'] or r['code']} {r['name']}" for r in items) or "-"


def _render_one(d: dict[str, Any]) -> str:
    lines = [
        ("Reference", f"{d['code']}  {d['name']}"),
        ("Kind", d["kind"]),
        ("ID", d["external_id"] or "-"),
        ("Uses", _related(d["uses"])),
        ("Used by", _related(d["used_by"])),
        ("Attributed to", _related(d["attributed_to"])),
    ]
    lines += [(k, str(v)) for k, v in d["attributes"].items() if v not in (None, "", [])]
    text = "\n".join(f"{k:<15}{v}" for k, v in lines)
    if d["description"]:
        text += f"\n\n{d['description']}"
    if d["linked_in"]:
        text += "\n\n" + table(
            [
                (x["incident"], x["link"], x["type"], x["source"], x["review_state"])
                for x in d["linked_in"]
            ],
            ["INCIDENT", "LINK", "TYPE", "VIA", "REVIEW STATE"],
        )
    if d["hidden_incidents"]:
        text += f"\n\n{d['hidden_incidents']} more Incident(s) you cannot open link to this item."
    return text


@app.command("list")
def list_(
    ctx: typer.Context,
    kind: Annotated[
        str, typer.Argument(help="threat_actor, intrusion_set, attack_pattern or vulnerability")
    ],
    q: Annotated[str | None, typer.Option(help="Match code, name, id or alias")] = None,
    limit: Annotated[int, typer.Option()] = 100,
) -> None:
    """List Reference Data of one kind."""
    st = state(ctx)
    params: dict[str, Any] = {"kind": kind, "limit": limit}
    if q:
        params["q"] = q
    emit(st, st.api.get("/reference-data", params=params), _render_list)


@app.command()
def show(
    ctx: typer.Context, ref: Annotated[str, typer.Argument(help="REF- code, T-id or CVE")]
) -> None:
    """Show an item, what it uses, and where your Incidents link to it."""
    st = state(ctx)
    emit(st, st.api.get(f"/reference-data/{ref}"), _render_one)


@app.command()
def add(
    ctx: typer.Context,
    kind: Annotated[
        str, typer.Argument(help="threat_actor, intrusion_set, attack_pattern or vulnerability")
    ],
    name: str,
    external_id: Annotated[str | None, typer.Option(help="T-id or CVE id")] = None,
    description: Description = None,
    alias: Aliases = None,
    motivation: Motivation = None,
    tactic: Annotated[
        list[str] | None, typer.Option(help="Attack Pattern tactic; repeatable")
    ] = None,
    platform: Annotated[list[str] | None, typer.Option(help="Platform; repeatable")] = None,
    cvss: Annotated[float | None, typer.Option(help="Vulnerability CVSS score")] = None,
    published: Annotated[str | None, typer.Option(help="Vulnerability publication date")] = None,
) -> None:
    """Add an item (Leads and Admins)."""
    st = state(ctx)
    body = {
        "kind": kind,
        "name": name,
        "external_id": external_id,
        "description": description or "",
        "attributes": _attributes(alias, motivation, tactic, platform, cvss, published),
    }
    made = st.api.post("/reference-data", body)
    emit(st, made, lambda i: f"Added {i['code']} {i['name']}")


@app.command()
def edit(
    ctx: typer.Context,
    ref: str,
    name: Annotated[str | None, typer.Option()] = None,
    description: Description = None,
    alias: Aliases = None,
    motivation: Motivation = None,
    tactic: Annotated[list[str] | None, typer.Option(help="Replaces the tactics")] = None,
    platform: Annotated[list[str] | None, typer.Option(help="Replaces the platforms")] = None,
    cvss: Annotated[float | None, typer.Option()] = None,
    published: Annotated[str | None, typer.Option()] = None,
) -> None:
    """Change an item; fields given replace the stored values."""
    st = state(ctx)
    body: dict[str, Any] = {}
    if name is not None:
        body["name"] = name
    if description is not None:
        body["description"] = description
    attrs = _attributes(alias, motivation, tactic, platform, cvss, published)
    if attrs:
        body["attributes"] = attrs
    if not body:
        fail("Nothing to change")
    updated = st.api.patch(f"/reference-data/{ref}", body)
    emit(st, updated, lambda i: f"Updated {i['code']} {i['name']}")


@app.command()
def relate(
    ctx: typer.Context,
    ref: str,
    type_: Annotated[str, typer.Argument(metavar="TYPE", help="uses or attributed-to")],
    target: str,
) -> None:
    """State that an Intrusion Set or Threat Actor uses an Attack Pattern, or a Threat Actor is
    attributed-to an Intrusion Set."""
    st = state(ctx)
    done = st.api.post(f"/reference-data/{ref}/relations", {"type": type_, "target": target})
    emit(st, done, lambda d: f"{d['code']} {type_} {target}")


@app.command("import")
def import_(
    ctx: typer.Context,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False)],
) -> None:
    """Load an offline STIX 2.1 bundle (MITRE ATT&CK, CVEs) through the API. Idempotent."""
    st = state(ctx)
    with file.open("rb") as fh:
        done = st.api.upload("/reference-data/import", {}, file.name, fh)
    emit(
        st,
        done,
        lambda r: (
            f"Loaded {file.name}: "
            + ", ".join(f"{n} {k}" for k, n in r["counts"].items() if n)
            + f" ({r['skipped']} skipped)"
        ),
    )
