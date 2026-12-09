import csv
import hashlib
import json
import uuid
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="entity",
    help="The Entity registry: servers, applications, accounts and their identifiers over time",
    no_args_is_help=True,
)

REF = typer.Argument(metavar="ENTITY", help="Entity reference (ENT-1) or id")
NAMESPACES = ("hostname", "fqdn", "ip", "mac", "aws_instance_id", "username", "email")
KINDS = (
    "server",
    "application",
    "account",
    "ip",
    "domain",
    "process",
    "file",
    "dataset",
    "actor",
)
BATCH_SIZE = 100
IdentifierOption = Annotated[
    list[str] | None,
    typer.Option(
        "--identifier",
        help="NAMESPACE=VALUE[,from=TIME][,to=TIME][,source=TEXT]; repeat for several",
    ),
]
ReasonOption = Annotated[str | None, typer.Option("--reason", help="Why you are recording this")]


def parse_identifier(spec: str, default_source: str = "cli") -> dict[str, Any]:
    """`ip=10.0.0.5,from=2026-01-01,to=2026-09-30` as an API identifier; fail on anything else."""
    head, *options = spec.split(",")
    namespace, separator, value = head.partition("=")
    if separator == "" or namespace not in NAMESPACES or value.strip() == "":
        fail(f"Identifier {spec!r} must start NAMESPACE=VALUE; namespaces: {', '.join(NAMESPACES)}")
    identifier: dict[str, Any] = {
        "namespace": namespace,
        "value": value.strip(),
        "valid_from": None,
        "valid_to": None,
        "source": default_source,
    }
    keys = {"from": "valid_from", "to": "valid_to", "source": "source"}
    for option in options:
        key, _, text = option.partition("=")
        if key not in keys or text == "":
            fail(f"Identifier {spec!r}: unknown option {option!r}; use from=, to= or source=")
        identifier[keys[key]] = text
    return identifier


def _identifier_text(identifier: dict[str, Any]) -> str:
    start = identifier["valid_from"]
    end = identifier["valid_to"]
    window = "always" if start is None and end is None else f"{start or '...'} to {end or '...'}"
    return f"{identifier['namespace']}={identifier['value']} ({window})"


def _render_entity(entity: dict[str, Any]) -> str:
    lines = [
        f"{entity['reference']}  {entity['name']}  [{entity['kind']}]",
        f"Revision {entity['revision_number']} ({entity['revision_id']}), "
        f"recorded {utc(entity['recorded_at'])} by {entity['recorded_by']}",
    ]
    if entity.get("merged_into"):
        lines.append(f"Merged into {entity['merged_into']}: references to it mean that Entity")
    if entity["reason"]:
        lines.append(f"Reason: {entity['reason']}")
    if entity["description"]:
        lines.append(entity["description"])
    lines.append("Identifiers:")
    lines.extend(f"  {_identifier_text(i)}  source {i['source']}" for i in entity["identifiers"])
    return "\n".join(lines)


def _render_clash(body: dict[str, Any]) -> str:
    return "\n".join(
        f"{m['requested']['namespace']}={m['requested']['value']} is held by "
        f"{m['entity']['reference']} {m['entity']['name']}"
        for m in body["matches"]
    )


@app.command("list")
def list_(
    ctx: typer.Context,
    kind: Annotated[str | None, typer.Option("--kind", help=f"One of: {', '.join(KINDS)}")] = None,
    text: Annotated[
        str | None, typer.Option("--q", help="Match a name or an identifier value")
    ] = None,
) -> None:
    """List Entities, by reference."""
    st = state(ctx)
    params = {k: v for k, v in {"kind": kind, "q": text}.items() if v}
    rows = all_rows(st.api, "/entities", params)

    def render(entities: list[dict[str, Any]]) -> str:
        return table(
            [
                (
                    e["reference"],
                    e["kind"],
                    e["name"],
                    ", ".join(i["value"] for i in e["identifiers"][:3]),
                    e["revision_number"],
                )
                for e in entities
            ],
            ["REFERENCE", "KIND", "NAME", "IDENTIFIERS", "REVISION"],
        )

    emit(st, rows, render)


@app.command()
def show(
    ctx: typer.Context,
    entity: Annotated[str, REF],
    as_of: Annotated[
        str | None, typer.Option("--as-of", help="Show it as recorded at this time (ISO 8601)")
    ] = None,
) -> None:
    """Show one Entity at its current Revision, or as recorded at a past time."""
    st = state(ctx)
    params = {"as_of": as_of} if as_of else {}
    emit(st, st.api.get(f"/entities/{entity}", params=params), _render_entity)


@app.command()
def history(ctx: typer.Context, entity: Annotated[str, REF]) -> None:
    """List every Revision of an Entity, newest first, with who recorded it and why."""
    st = state(ctx)
    rows = all_rows(st.api, f"/entities/{entity}/revisions")

    def render(revisions: list[dict[str, Any]]) -> str:
        return table(
            [
                (
                    r["number"],
                    utc(r["recorded_at"]),
                    r["recorded_by"],
                    r["agent_run_id"] or "-",
                    r["reason"] or "-",
                )
                for r in revisions
            ],
            ["REVISION", "RECORDED", "BY", "AGENT RUN", "REASON"],
        )

    emit(st, rows, render)


@app.command()
def resolve(
    ctx: typer.Context,
    namespace: Annotated[str, typer.Argument(help=f"One of: {', '.join(NAMESPACES)}")],
    value: Annotated[str, typer.Argument(help="The identifier value, e.g. 10.0.0.5")],
    at: Annotated[
        str | None, typer.Option("--at", help="The time to look up (ISO 8601); default now")
    ] = None,
) -> None:
    """Find the Entity that held an identifier at a time. Never creates one; exits 1 if none did."""
    st = state(ctx)
    params = {"namespace": namespace, "value": value, **({"at": at} if at else {})}
    emit(st, st.api.get("/entities/resolve", params=params), _render_entity)


@app.command()
def register(
    ctx: typer.Context,
    name: Annotated[str, typer.Argument(help="Display name, e.g. WEB-03")],
    identifier: IdentifierOption = None,
    kind: Annotated[str, typer.Option("--kind", help=f"One of: {', '.join(KINDS)}")] = "server",
    description: Annotated[str | None, typer.Option("--description")] = None,
    reason: ReasonOption = None,
) -> None:
    """Register an Entity. Resolve first: an identifier held by another Entity is refused (409)."""
    st = state(ctx)
    if not identifier:
        fail("Give at least one --identifier NAMESPACE=VALUE.")
    body = {
        "kind": kind,
        "name": name,
        "description": description,
        "identifiers": [parse_identifier(spec) for spec in identifier],
        "reason": reason,
    }
    emit(st, st.api.post("/entities", body), lambda e: f"Registered {_render_entity(e)}")


@app.command()
def revise(
    ctx: typer.Context,
    entity: Annotated[str, REF],
    reason: Annotated[str, typer.Option("--reason", help="Why you are changing it")],
    name: Annotated[str | None, typer.Option("--name")] = None,
    kind: Annotated[str | None, typer.Option("--kind")] = None,
    description: Annotated[str | None, typer.Option("--description")] = None,
    add_identifier: Annotated[
        list[str] | None,
        typer.Option("--add-identifier", help="Same form as register --identifier"),
    ] = None,
    end_identifier: Annotated[
        list[str] | None,
        typer.Option(
            "--end-identifier",
            help="NAMESPACE=VALUE,to=TIME: end a held identifier at TIME (keeps its history)",
        ),
    ] = None,
) -> None:
    """Record a new Revision of an Entity: read the current one, apply your changes, send it."""
    st = state(ctx)
    current = st.api.get(f"/entities/{entity}")
    identifiers: list[dict[str, Any]] = current["identifiers"]
    for spec in end_identifier or []:
        wanted = parse_identifier(spec)
        if wanted["valid_to"] is None:
            fail(f"--end-identifier {spec!r} needs to=TIME")
        matches = [
            i
            for i in identifiers
            if (i["namespace"], i["value"]) == (wanted["namespace"], wanted["value"])
            and i["valid_to"] is None
        ]
        if not matches:
            fail(f"{wanted['namespace']}={wanted['value']} has no open-ended window on this Entity")
        for found in matches:
            found["valid_to"] = wanted["valid_to"]
    identifiers = [*identifiers, *(parse_identifier(spec) for spec in add_identifier or [])]
    body = {
        "kind": kind or current["kind"],
        "name": name or current["name"],
        "description": description if description is not None else current["description"],
        "identifiers": identifiers,
        "based_on": current["revision_id"],
        "reason": reason,
    }
    emit(st, st.api.patch(f"/entities/{entity}", body), lambda e: f"Revised {_render_entity(e)}")


@app.command()
def merge(
    ctx: typer.Context,
    entity: Annotated[str, REF],
    into: Annotated[str, typer.Option("--into", help="The Entity to keep (ENT-1 or id)")],
    reason: Annotated[str, typer.Option("--reason", help="Why they are one Entity")],
) -> None:
    """Merge ENTITY into another: references to it then mean that Entity. Undo with a split."""
    st = state(ctx)
    current = st.api.get(f"/entities/{entity}")
    body = {"into": into, "based_on": current["revision_id"], "reason": reason}
    emit(
        st,
        st.api.post(f"/entities/{entity}/merge", body),
        lambda e: f"Merged {e['reference']} into {e['merged_into']}",
    )


@app.command()
def split(
    ctx: typer.Context,
    entity: Annotated[str, REF],
    reason: Annotated[str, typer.Option("--reason", help="Why they are different Entities")],
    name: Annotated[str | None, typer.Option("--name", help="Name of the new Entity")] = None,
    move: Annotated[
        list[str] | None,
        typer.Option("--move", help="NAMESPACE=VALUE[,from=TIME][,to=TIME] held now; repeat"),
    ] = None,
    kind: Annotated[
        str | None, typer.Option("--kind", help="Kind of the new Entity; default the same")
    ] = None,
    description: Annotated[str | None, typer.Option("--description")] = None,
) -> None:
    """Split ENTITY: move identifiers to a new Entity; on a merged Entity, undo the merge."""
    st = state(ctx)
    current = st.api.get(f"/entities/{entity}")
    if current["merged_into"] is not None:
        body: dict[str, Any] = {"based_on": current["revision_id"], "reason": reason}
        emit(
            st,
            st.api.post(f"/entities/{entity}/split", body),
            lambda r: (
                f"Undid the merge of {r['created']['reference']} into {r['source']['reference']}"
            ),
        )
        return
    if name is None or not move:
        fail("Name the new Entity with --name and the identifiers to move with --move")
    moved = []
    for spec in move:
        identifier = parse_identifier(spec)
        identifier.pop("source")
        moved.append(identifier)
    body = {
        "kind": kind or current["kind"],
        "name": name,
        "description": description,
        "identifiers": moved,
        "based_on": current["revision_id"],
        "reason": reason,
    }
    emit(
        st,
        st.api.post(f"/entities/{entity}/split", body),
        lambda r: f"Split {r['source']['reference']}; created {_render_entity(r['created'])}",
    )


def _read_inventory(path: Path) -> list[dict[str, Any]]:
    """Entities from a CSV (name, kind, description, one column per namespace) or a JSON list."""
    source = f"import:{path.name}"
    if path.suffix.lower() == ".json":
        loaded = json.loads(path.read_text())
        if not isinstance(loaded, list):
            fail(f"{path} must hold a JSON list of Entities")
        items: list[dict[str, Any]] = loaded
        for item in items:
            for identifier in item.get("identifiers", []):
                identifier.setdefault("source", source)
        return items

    with path.open(newline="") as handle:
        reader = csv.DictReader(handle)
        columns = set(reader.fieldnames or [])
        unknown = columns - {"name", "kind", "description", *NAMESPACES}
        if "name" not in columns or unknown:
            fail(
                f"{path}: need a name column; other columns must be kind, description or one of "
                f"{', '.join(NAMESPACES)}"
                + (f" (unknown: {', '.join(sorted(unknown))})" if unknown else "")
            )
        rows = list(reader)
    return [
        {
            "kind": (row.get("kind") or "server").strip(),
            "name": (row["name"] or "").strip(),
            "description": (row.get("description") or "").strip() or None,
            "identifiers": [
                parse_identifier(f"{namespace}={value.strip()}", source)
                for namespace in NAMESPACES
                for value in (row.get(namespace) or "").split(";")
                if value.strip()
            ],
        }
        for row in rows
    ]


def batch_key(batch: list[dict[str, Any]]) -> str:
    """The same batch always gets the same key, so a re-run replays instead of repeating."""
    digest = hashlib.sha256(json.dumps(batch, sort_keys=True).encode()).hexdigest()
    return str(uuid.uuid5(uuid.NAMESPACE_URL, f"imladris-entity-import:{digest}"))


@app.command("import")
def import_(
    ctx: typer.Context,
    file: Annotated[
        Path, typer.Argument(exists=True, dir_okay=False, help="Inventory .csv or .json")
    ],
    reason: Annotated[str, typer.Option("--reason", help="Recorded on every Revision")] = (
        "Estate inventory import"
    ),
) -> None:
    """Import an estate inventory in batches. Safe to repeat: known Entities are not duplicated."""
    st = state(ctx)
    items = _read_inventory(file)
    totals = {"created": 0, "existing": 0, "clash": 0, "invalid": 0}
    problems: list[str] = []
    for start in range(0, len(items), BATCH_SIZE):
        batch = items[start : start + BATCH_SIZE]
        response = st.api.request(
            "POST",
            "/entities/bulk",
            json={"items": batch, "reason": reason},
            headers={"Idempotency-Key": batch_key(batch)},
        )
        for result in response["results"]:
            totals[result["status"]] += 1
            label = f"item {start + result['index'] + 1} ({batch[result['index']].get('name')})"
            if result["status"] == "clash":
                problems.append(f"{label}: clash\n{_render_clash(result)}")
            elif result["status"] == "invalid":
                detail = "; ".join(m for ms in result["errors"].values() for m in ms)
                problems.append(f"{label}: invalid, {detail}")

    summary = {"total": len(items), **totals, "problems": problems}

    def render(data: dict[str, Any]) -> str:
        head = (
            f"{data['total']} items: {totals['created']} created, {totals['existing']} already "
            f"registered, {totals['clash']} clashes, {totals['invalid']} invalid"
        )
        return "\n".join([head, *data["problems"]])

    emit(st, summary, render)
    if problems:
        raise typer.Exit(1)
