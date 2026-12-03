import json
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="imports",
    help="Import Bundles: load parsed records into an Incident, review and roll them back",
    no_args_is_help=True,
)

_NDJSON = {".ndjson", ".jsonl"}


def _counts(batch: dict[str, Any]) -> str:
    return ", ".join(f"{c['records']} {c['type']}" for c in batch["counts"]) or "no records"


def _render_batch(batch: dict[str, Any]) -> str:
    author = batch["author"]
    if batch["author_issuer"]:
        author += f" (token issued by {batch['author_issuer']})"
    lines = [
        f"{batch['code']}  {batch['source']}  bundle v{batch['bundle_version']}",
        f"Author: {author}  Received: {utc(batch['received_at'])}",
        f"sha256: {batch['sha256']}",
        f"{batch['records']} records ({batch['created']} created, {batch['matched']} matched): "
        f"{_counts(batch)}",
        f"Review State: {batch['review_state']}",
    ]
    for w in batch["validation_warnings"]:
        lines.append(f"warning: {w['count']} {w['type']} records: {w['message']}")
    if batch["rolled_back_at"]:
        lines.append(f"ROLLED BACK by {batch['rolled_back_by']} at {utc(batch['rolled_back_at'])}")
    return "\n".join(lines)


def _render_result(result: dict[str, Any]) -> str:
    head = "Already imported; nothing changed." if result["already_imported"] else "Imported."
    return f"{head}\n{_render_batch(result['batch'])}"


@app.command()
def push(
    ctx: typer.Context,
    code: str,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, help="An Import Bundle")],
) -> None:
    """Send an Import Bundle (JSON, or NDJSON for .ndjson/.jsonl) as one Import."""
    st = state(ctx)
    kind = "application/x-ndjson" if file.suffix.lower() in _NDJSON else "application/json"
    result = st.api.send_bytes(f"/incidents/{code}/imports", file.read_bytes(), kind)
    emit(st, result, _render_result)


@app.command("list")
def list_(ctx: typer.Context, code: str) -> None:
    """List the Incident's Imports, newest first."""
    st = state(ctx)

    def render(items: list[dict[str, Any]]) -> str:
        rows = [
            (
                i["code"],
                i["source"],
                i["author"],
                i["records"],
                i["review_state"] if not i["rolled_back_at"] else "rolled back",
                utc(i["received_at"]),
            )
            for i in items
        ]
        return table(rows, ["CODE", "SOURCE", "AUTHOR", "RECORDS", "STATE", "RECEIVED"])

    emit(st, st.api.get(f"/incidents/{code}/imports"), render)


@app.command()
def show(ctx: typer.Context, code: str, import_code: str) -> None:
    """Show one Import: Author, source, bundle hash, counts and warnings."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{code}/imports/{import_code}"), _render_batch)


@app.command()
def records(
    ctx: typer.Context,
    code: str,
    import_code: str,
    type_: Annotated[str | None, typer.Option("--type", help="observation, event, ...")] = None,
    review_state: Annotated[str | None, typer.Option(help="proposed, accepted, rejected")] = None,
    warnings_only: Annotated[bool, typer.Option(help="Only records with a warning")] = False,
    limit: Annotated[int, typer.Option(help="At most this many (max 500)")] = 100,
) -> None:
    """List the records an Import created or matched."""
    st = state(ctx)
    params = {"type": type_, "review_state": review_state, "limit": limit}
    query = "&".join(f"{k}={v}" for k, v in params.items() if v)
    if warnings_only:
        query += "&warnings_only=true"
    data = st.api.get(f"/incidents/{code}/imports/{import_code}/records?{query}")

    def render(page: dict[str, Any]) -> str:
        rows = [
            (
                r["code"],
                r["type"],
                r["record"],
                r["outcome"],
                "rolled back" if r["tombstoned"] else (r["review_state"] or "-"),
                "; ".join(r["warnings"]),
            )
            for r in page["items"]
        ]
        head = ["CODE", "TYPE", "RECORD", "OUTCOME", "STATE", "WARNINGS"]
        return f"{table(rows, head)}\n\nShowing {len(rows)} of {page['total']}"

    emit(st, data, render)


@app.command()
def rollback(
    ctx: typer.Context,
    code: str,
    import_code: str,
    confirm: Annotated[
        str | None, typer.Option(help="Type the Import code to roll it back; omit to preview")
    ] = None,
) -> None:
    """Preview a rollback, or with --confirm tombstone every record the Import created."""
    st = state(ctx)
    base = f"/incidents/{code}/imports/{import_code}"
    if confirm is None:

        def preview(p: dict[str, Any]) -> str:
            counts = ", ".join(f"{n} {t}" for t, n in p["counts"].items()) or "nothing"
            lines = [f"Rolling back {p['code']} would tombstone {p['total']} records: {counts}."]
            for d in p["dependents"]:
                lines.append(f"  {d['claim']} ({d['author']}) cites {d['cites']}: {d['effect']}")
            lines.append(f"Run again with --confirm {p['code']} to proceed.")
            return "\n".join(lines)

        emit(st, st.api.get(f"{base}/rollback-preview"), preview)
        return
    emit(st, st.api.post(f"{base}/rollback", {"confirm": confirm}), _render_batch)


@app.command()
def restore(ctx: typer.Context, code: str, import_code: str, record: str) -> None:
    """Bring one rolled-back record back (restore Observations before the claims that use them)."""
    st = state(ctx)
    done = st.api.post(f"/incidents/{code}/imports/{import_code}/records/{record}/restore", {})
    emit(st, done, lambda r: f"Restored {r['code']}: {r['record']}")


@app.command()
def accept(ctx: typer.Context, code: str, import_code: str) -> None:
    """Accept every proposed claim of the Import that is Supported (Analyst or Lead)."""
    st = state(ctx)

    def render(r: dict[str, Any]) -> str:
        lines = [f"Accepted {len(r['accepted'])}: {', '.join(r['accepted']) or '-'}"]
        lines += [f"Left proposed {s['code']}: {s['reason']}" for s in r["skipped"]]
        return "\n".join(lines)

    emit(st, st.api.post(f"/incidents/{code}/imports/{import_code}/accept", {}), render)


@app.command()
def schema(ctx: typer.Context) -> None:
    """Print the JSON Schema of the current Import Bundle."""
    st = state(ctx)
    data = st.api.get("/import-bundle/schema")
    if not isinstance(data, dict):
        fail("Unexpected schema response")
    emit(st, data, lambda d: json.dumps(d, indent=2))
