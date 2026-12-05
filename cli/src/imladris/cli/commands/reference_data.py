import time
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="reference-data",
    help="Reference Data shared across Incidents: Threat Actors, Intrusion Sets, "
    "Attack Patterns, Malware, Tools and Vulnerabilities",
    no_args_is_help=True,
)

Aliases = Annotated[list[str] | None, typer.Option("--alias", help="Alias; repeatable")]
Motivation = Annotated[str | None, typer.Option(help="Motivation, e.g. Financial")]
Description = Annotated[str | None, typer.Option(help="Description")]
IsFamily = Annotated[
    bool | None,
    typer.Option("--is-family/--single-sample", help="Malware: a family (default) or one sample"),
]
MalwareTypes = Annotated[
    list[str] | None, typer.Option("--malware-type", help="Malware type, e.g. ransomware")
]
ToolTypes = Annotated[
    list[str] | None, typer.Option("--tool-type", help="Tool type, e.g. remote-access")
]
KINDS = "threat_actor, intrusion_set, attack_pattern, malware, tool or vulnerability"


def _attributes(
    aliases: list[str] | None,
    motivation: str | None,
    tactics: list[str] | None,
    platforms: list[str] | None,
    cvss: float | None,
    published: str | None,
    is_family: bool | None = None,
    malware_types: list[str] | None = None,
    tool_types: list[str] | None = None,
) -> dict[str, Any]:
    given = {
        "aliases": aliases,
        "motivation": motivation,
        "tactics": tactics,
        "platforms": platforms,
        "cvss_score": cvss,
        "published": published,
        "is_family": is_family,
        "malware_types": malware_types,
        "tool_types": tool_types,
    }
    return {k: v for k, v in given.items() if v is not None}


def _new_item(
    kind: str,
    name: str,
    external_id: str | None,
    description: str | None,
    alias: list[str] | None,
    motivation: str | None,
    tactic: list[str] | None,
    platform: list[str] | None,
    cvss: float | None,
    published: str | None,
    is_family: bool | None,
    malware_types: list[str] | None,
    tool_types: list[str] | None,
) -> dict[str, Any]:
    return {
        "kind": kind,
        "name": name,
        "external_id": external_id,
        "description": description or "",
        "attributes": _attributes(
            alias,
            motivation,
            tactic,
            platform,
            cvss,
            published,
            is_family,
            malware_types,
            tool_types,
        ),
    }


Version = Annotated[int, typer.Option(help="The version you read (see `reference-data show`)")]


def _changes(
    name: str | None,
    description: str | None,
    attrs: dict[str, Any],
) -> dict[str, Any]:
    body: dict[str, Any] = {}
    if name is not None:
        body["name"] = name
    if description is not None:
        body["description"] = description
    if attrs:
        body["attributes"] = attrs
    if not body:
        fail("Nothing to change")
    return body


def _render_list(data: dict[str, Any]) -> str:
    rows = [
        (
            i["code"],
            i["external_id"] or "-",
            i["name"],
            i["attack_patterns"],
            i.get("version", "-"),
            utc(i["updated_at"]),
        )
        for i in data["items"]
    ]
    text = table(rows, ["CODE", "ID", "NAME", "ATTACK PATTERNS", "VERSION", "UPDATED"])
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
        ("Version", str(d.get("version", "-"))),
        ("Kind", d["kind"]),
        ("ID", d["external_id"] or "-"),
        ("Uses", _related(d["uses"])),
        ("Used by", _related(d["used_by"])),
        ("Attributed to", _related(d["attributed_to"])),
    ]
    shown = ((k, v) for k, v in d["attributes"].items() if k != "external_references")
    lines += [(k, str(v)) for k, v in shown if v not in (None, "", [])]
    text = "\n".join(f"{k:<15}{v}" for k, v in lines)
    if d["description"]:
        text += f"\n\n{d['description']}"
    if d.get("linked_in"):
        text += "\n\n" + table(
            [
                (x["incident"], x["link"], x["type"], x["source"], x["review_state"])
                for x in d["linked_in"]
            ],
            ["INCIDENT", "LINK", "TYPE", "VIA", "REVIEW STATE"],
        )
    if d.get("hidden_incidents"):
        text += f"\n\n{d['hidden_incidents']} more Incident(s) you cannot open link to this item."
    return text


@app.command("list")
def list_(
    ctx: typer.Context,
    kind: Annotated[str, typer.Argument(help=KINDS)],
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


def _must_edit_directly(st: Any) -> None:
    access = st.api.get("/reference-data", params={"kind": "threat_actor", "limit": 1})
    if not access["can_edit"] and access["can_propose"]:
        fail(
            "Only a Lead or an Admin changes Reference Data directly. "
            "Propose it for review with `imladris reference-data propose`."
        )


@app.command()
def add(
    ctx: typer.Context,
    kind: Annotated[str, typer.Argument(help=KINDS)],
    name: str,
    external_id: Annotated[str | None, typer.Option(help="T-id, S-id or CVE id")] = None,
    description: Description = None,
    alias: Aliases = None,
    motivation: Motivation = None,
    tactic: Annotated[
        list[str] | None, typer.Option(help="Attack Pattern tactic; repeatable")
    ] = None,
    platform: Annotated[list[str] | None, typer.Option(help="Platform; repeatable")] = None,
    cvss: Annotated[float | None, typer.Option(help="Vulnerability CVSS score")] = None,
    published: Annotated[str | None, typer.Option(help="Vulnerability publication date")] = None,
    is_family: IsFamily = None,
    malware_type: MalwareTypes = None,
    tool_type: ToolTypes = None,
) -> None:
    """Add an item (Leads and Admins; Analysts use `propose add`)."""
    st = state(ctx)
    _must_edit_directly(st)
    body = _new_item(
        kind,
        name,
        external_id,
        description,
        alias,
        motivation,
        tactic,
        platform,
        cvss,
        published,
        is_family,
        malware_type,
        tool_type,
    )
    made = st.api.post("/reference-data", body)
    emit(st, made, lambda i: f"Added {i['code']} {i['name']}")


@app.command()
def edit(
    ctx: typer.Context,
    ref: str,
    version: Version,
    name: Annotated[str | None, typer.Option()] = None,
    description: Description = None,
    alias: Aliases = None,
    motivation: Motivation = None,
    tactic: Annotated[list[str] | None, typer.Option(help="Replaces the tactics")] = None,
    platform: Annotated[list[str] | None, typer.Option(help="Replaces the platforms")] = None,
    cvss: Annotated[float | None, typer.Option()] = None,
    published: Annotated[str | None, typer.Option()] = None,
    is_family: IsFamily = None,
    malware_type: MalwareTypes = None,
    tool_type: ToolTypes = None,
) -> None:
    """Change an item; fields given replace the stored values. A stale --version is refused with
    the current item (Analysts use `propose edit`)."""
    st = state(ctx)
    _must_edit_directly(st)
    body = _changes(
        name,
        description,
        _attributes(
            alias,
            motivation,
            tactic,
            platform,
            cvss,
            published,
            is_family,
            malware_type,
            tool_type,
        ),
    )
    updated = st.api.patch(f"/reference-data/{ref}", {"version": version, **body})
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


def _import_summary(name: str, job: dict[str, Any]) -> str:
    counts = job["counts"]
    loaded = ", ".join(f"{n} {k}" for k, n in counts.items() if n)
    return f"Loaded {name}: {loaded or 'nothing new'} ({job['skipped']} skipped)"


def _await_import(st: Any, job: dict[str, Any], timeout: int) -> dict[str, Any]:
    deadline = time.monotonic() + timeout
    while job["status"] in ("queued", "running"):
        if time.monotonic() >= deadline:
            fail(
                f"Import {job['id']} is still {job['status']}; "
                f"see `reference-data imports {job['id']}`"
            )
        time.sleep(POLL_SECONDS)
        job = st.api.get(f"/reference-data/imports/{job['id']}")
    if job["status"] == "failed":
        fail(f"Import failed: {job['error']}")
    return job


POLL_SECONDS = 1.0


@app.command("import")
def import_(
    ctx: typer.Context,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False)],
    wait: Annotated[bool, typer.Option(help="Wait for the background load to finish")] = True,
    timeout: Annotated[int, typer.Option(help="Seconds to wait")] = 600,
) -> None:
    """Load an offline STIX 2.1 bundle (MITRE ATT&CK, CVEs) in the background (Leads and Admins).
    Loading again changes nothing that is already held."""
    st = state(ctx)
    with file.open("rb") as fh:
        job = st.api.upload("/reference-data/imports", {}, file.name, fh)
    if wait:
        job = _await_import(st, job, timeout)
    emit(
        st,
        job,
        lambda j: (
            _import_summary(file.name, j)
            if j["status"] == "succeeded"
            else f"Queued {file.name} as import {j['id']}"
        ),
    )


@app.command("imports")
def show_import(ctx: typer.Context, import_id: str) -> None:
    """Show the state of a bundle import."""
    st = state(ctx)
    job = st.api.get(f"/reference-data/imports/{import_id}")
    emit(
        st,
        job,
        lambda j: (
            f"{j['id']}  {j['source']}  {j['status']}"
            + (f"\n{_import_summary(j['source'], j)}" if j["status"] == "succeeded" else "")
            + (f"\nError: {j['error']}" if j["error"] else "")
        ),
    )


proposals_app = typer.Typer(
    name="propose",
    help="Propose a change for a Lead or Admin to review (Analysts)",
    no_args_is_help=True,
)
app.add_typer(proposals_app)


def _render_proposal(p: dict[str, Any]) -> str:
    text = f"{p['id']}  {p['action']} {p['kind']} {p['name']}  {p['state']}  by {p['proposed_by']}"
    if p["reason"]:
        text += f"\nReason: {p['reason']}"
    return text


@proposals_app.command("add")
def propose_add(
    ctx: typer.Context,
    kind: Annotated[str, typer.Argument(help=KINDS)],
    name: str,
    external_id: Annotated[str | None, typer.Option(help="T-id, S-id or CVE id")] = None,
    description: Description = None,
    alias: Aliases = None,
    motivation: Motivation = None,
    tactic: Annotated[
        list[str] | None, typer.Option(help="Attack Pattern tactic; repeatable")
    ] = None,
    platform: Annotated[list[str] | None, typer.Option(help="Platform; repeatable")] = None,
    cvss: Annotated[float | None, typer.Option(help="Vulnerability CVSS score")] = None,
    published: Annotated[str | None, typer.Option(help="Vulnerability publication date")] = None,
    is_family: IsFamily = None,
    malware_type: MalwareTypes = None,
    tool_type: ToolTypes = None,
) -> None:
    """Propose adding an item."""
    st = state(ctx)
    item = _new_item(
        kind,
        name,
        external_id,
        description,
        alias,
        motivation,
        tactic,
        platform,
        cvss,
        published,
        is_family,
        malware_type,
        tool_type,
    )
    made = st.api.post("/reference-data/proposals", {"action": "create", "create": item})
    emit(st, made, lambda p: "Proposed. " + _render_proposal(p))


@proposals_app.command("edit")
def propose_edit(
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
    is_family: IsFamily = None,
    malware_type: MalwareTypes = None,
    tool_type: ToolTypes = None,
) -> None:
    """Propose changing an item."""
    st = state(ctx)
    change = _changes(
        name,
        description,
        _attributes(
            alias,
            motivation,
            tactic,
            platform,
            cvss,
            published,
            is_family,
            malware_type,
            tool_type,
        ),
    )
    made = st.api.post(
        "/reference-data/proposals", {"action": "edit", "reference": ref, "edit": change}
    )
    emit(st, made, lambda p: "Proposed. " + _render_proposal(p))


@app.command("proposals")
def list_proposals(
    ctx: typer.Context,
    state_: Annotated[
        str | None, typer.Option("--state", help="proposed, accepted or rejected")
    ] = None,
) -> None:
    """List proposed changes: all of them for a Lead or Admin, your own otherwise."""
    st = state(ctx)
    params = {"state": state_} if state_ else {}
    emit(
        st,
        st.api.get("/reference-data/proposals", params=params),
        lambda items: table(
            [
                (p["id"], p["action"], p["kind"], p["name"], p["state"], p["proposed_by"])
                for p in items
            ],
            ["ID", "ACTION", "KIND", "NAME", "STATE", "PROPOSED BY"],
        ),
    )


@app.command()
def accept(ctx: typer.Context, proposal: str) -> None:
    """Apply a proposed change (Leads and Admins)."""
    st = state(ctx)
    done = st.api.post(f"/reference-data/proposals/{proposal}/accept", {})
    emit(st, done, lambda p: "Accepted. " + _render_proposal(p))


@app.command()
def reject(
    ctx: typer.Context, proposal: str, reason: Annotated[str, typer.Option(help="Why")]
) -> None:
    """Reject a proposed change (Leads and Admins)."""
    st = state(ctx)
    done = st.api.post(f"/reference-data/proposals/{proposal}/reject", {"reason": reason})
    emit(st, done, lambda p: "Rejected. " + _render_proposal(p))
