import json
import time
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import State, emit, state, table, utc

app = typer.Typer(
    name="imports",
    help="Import Bundles: load parsed records into an Incident, review and roll them back",
    no_args_is_help=True,
)

_NDJSON = {".ndjson", ".jsonl"}
POLL_SECONDS = 1.0


def _counts(batch: dict[str, Any]) -> str:
    return ", ".join(f"{c['records']} {c['type']}" for c in batch["counts"]) or "no records"


def _review(batch: dict[str, Any]) -> str:
    if batch.get("rolled_back_at"):
        return f"{batch['rolled_back']} rolled back"
    r = batch["review"]
    return f"{r['accepted']} accepted, {r['proposed']} proposed, {r['rejected']} rejected"


def _render_parser(parser: dict[str, Any]) -> str:
    text = f"Parser: {parser['name']} {parser['version']}"
    if options := parser.get("options"):
        text += f" ({', '.join(f'{k}={v}' for k, v in options.items())})"
    if digest := parser.get("mapping_sha256"):
        text += f", mapping sha256: {digest}"
    return text


def _render_batch(batch: dict[str, Any]) -> str:
    author = batch["author"]
    if batch["author_issuer"]:
        author += f" (token issued by {batch['author_issuer']})"
    status = batch.get("status", "succeeded")
    lines = [
        f"{batch['code']}  {batch['source'] or '-'}  bundle v{batch['bundle_version'] or '-'}",
        f"Author: {author}  Received: {utc(batch['received_at'])}",
        f"sha256: {batch['sha256']}",
        f"{batch['records']} records ({batch['created']} created, {batch['matched']} matched): "
        f"{_counts(batch)}",
        f"Review State: {batch['review_state']}",
    ]
    if parser := batch.get("parser"):
        lines.insert(3, _render_parser(parser))
    if status != "succeeded":
        lines.insert(1, f"Status: {status}")
    for problem in batch.get("problems", []):
        lines.append(f"problem: {problem}")
    for w in batch["validation_warnings"]:
        lines.append(f"warning: {w['count']} {w['type']} records: {w['message']}")
    if batch["rolled_back_at"]:
        lines.append(f"ROLLED BACK by {batch['rolled_back_by']} at {utc(batch['rolled_back_at'])}")
    return "\n".join(lines)


def _render_result(result: dict[str, Any]) -> str:
    batch = result["batch"]
    if result["already_imported"]:
        head = "Already imported; nothing changed."
    elif batch.get("status") in ("queued", "running"):
        head = f"Queued as {batch['code']}; check it with `imports show`."
    else:
        head = "Imported."
    return f"{head}\n{_render_batch(batch)}"


def await_import(st: Any, incident: str, batch: dict[str, Any], timeout: int) -> dict[str, Any]:
    """Large bundles are validated by a worker: poll the Import until it succeeds or is refused."""
    deadline = time.monotonic() + timeout
    while batch.get("status") in ("queued", "running"):
        if time.monotonic() >= deadline:
            fail(
                f"{batch['code']} is still {batch['status']}; "
                f"see `imports show {incident} {batch['code']}`"
            )
        time.sleep(POLL_SECONDS)
        batch = st.api.get(f"/incidents/{incident}/imports/{batch['code']}")
    if batch.get("status") == "failed":
        problems = "\n".join(f"  {p}" for p in batch["problems"])
        fail(f"{batch['code']} was refused and changed nothing:\n{problems}")
    return batch


@app.command()
def push(
    ctx: typer.Context,
    code: str,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, help="An Import Bundle")],
    wait: Annotated[bool, typer.Option(help="Wait for a queued bundle to be validated")] = True,
    timeout: Annotated[int, typer.Option(help="Seconds to wait")] = 600,
) -> None:
    """Send an Import Bundle (JSON, or NDJSON for .ndjson/.jsonl) as one Import. Large bundles are
    queued and validated by a worker; this waits for the outcome unless --no-wait. Supported size:
    about 5,000 records per Import (at most 50 MiB); split anything larger into several bundles."""
    st = state(ctx)
    kind = "application/x-ndjson" if file.suffix.lower() in _NDJSON else "application/json"
    result = st.api.send_bytes(f"/incidents/{code}/imports", file.read_bytes(), kind)
    if wait:
        result = {**result, "batch": await_import(st, code, result["batch"], timeout)}
    emit(st, result, _render_result)


@app.command("list")
def list_(ctx: typer.Context, code: str) -> None:
    """List the Incident's Imports, newest first."""
    st = state(ctx)

    def render(items: list[dict[str, Any]]) -> str:
        rows = [
            (
                i["code"],
                i["source"] or "-",
                i["author"],
                i["records"],
                _review(i),
                "rolled back"
                if i["rolled_back_at"]
                else (
                    i["review_state"]
                    if i.get("status", "succeeded") == "succeeded"
                    else i["status"]
                ),
                utc(i["received_at"]),
            )
            for i in items
        ]
        return table(rows, ["CODE", "SOURCE", "AUTHOR", "RECORDS", "REVIEW", "STATE", "RECEIVED"])

    emit(st, st.api.get(f"/incidents/{code}/imports"), render)


@app.command()
def show(ctx: typer.Context, code: str, import_code: str) -> None:
    """Show one Import: status, Author, source, bundle hash, counts and warnings."""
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
        query += "&warnings_only=1"
    data = st.api.get(f"/incidents/{code}/imports/{import_code}/records?{query}")

    def render(page: dict[str, Any]) -> str:
        rows = [
            (
                r["code"],
                r["type"],
                r["record"],
                r["outcome"],
                "rolled back" if r["tombstoned"] else r["review_state"],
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
    with_dependents: Annotated[
        bool,
        typer.Option(
            "--with-dependents",
            help="Also roll back the later Imports that depend on it, newest first (a Lead only)",
        ),
    ] = False,
) -> None:
    """Preview a rollback, or with --confirm tombstone every record the Import created."""
    st = state(ctx)
    base = f"/incidents/{code}/imports/{import_code}"
    if with_dependents:
        _rollback_with_dependents(st, base, confirm)
        return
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


def _rollback_with_dependents(st: State, base: str, confirm: str | None) -> None:
    if confirm is None:

        def preview(p: dict[str, Any]) -> str:
            lines = [
                f"Rolling back {p['code']} with {len(p['imports'])} Imports, newest first, "
                f"would tombstone {p['total']} records:"
            ]
            for i in p["imports"]:
                counts = ", ".join(f"{n} {t}" for t, n in i["counts"].items()) or "nothing"
                lines.append(f"  {i['code']} ({i['source'] or '-'}, {i['author']}): {counts}")
            if p["blockers"]:
                lines.append("Blocked until these are withdrawn or re-pointed:")
                for b in p["blockers"]:
                    lines.append(f"  {b['claim']} ({b['author']}) rests on {b['cites']}")
            else:
                lines.append(f"Run again with --with-dependents --confirm {p['code']} to proceed.")
            return "\n".join(lines)

        emit(st, st.api.get(f"{base}/rollback-preview", params={"with_dependents": "1"}), preview)
        return

    def render(r: dict[str, Any]) -> str:
        codes = ", ".join(i["code"] for i in r["imports"])
        return f"Rolled back {codes} by {r['rolled_back_by']} at {r['rolled_back_at']}"

    emit(
        st,
        st.api.post(f"{base}/rollback", {"confirm": confirm, "with_dependents": True}),
        render,
    )


@app.command()
def restore(ctx: typer.Context, code: str, import_code: str, record: str) -> None:
    """Bring one rolled-back record back (restore Observations before the claims that use them)."""
    st = state(ctx)
    done = st.api.post(f"/incidents/{code}/imports/{import_code}/records/{record}/restore", {})
    emit(st, done, lambda r: f"Restored {r['code']}: {r['record']}")


@app.command()
def accept(
    ctx: typer.Context,
    code: str,
    import_code: str,
    wait: Annotated[bool, typer.Option(help="Wait for a queued accept to finish")] = True,
    timeout: Annotated[int, typer.Option(help="Seconds to wait")] = 3600,
) -> None:
    """Accept every proposed claim of the Import that is Supported (Analyst or Lead). A large Import
    is accepted by a worker; this shows progress and waits for the outcome unless --no-wait."""
    st = state(ctx)
    path = f"/incidents/{code}/imports/{import_code}/accept"
    run = st.api.post(path, {})
    if wait:
        run = await_accept(st, path, run, timeout)

    def render(r: dict[str, Any]) -> str:
        if r["status"] in ("queued", "running"):
            return (
                f"Accept {r['status']}: {r['done']} of {r['total']} claims; "
                "check with `imports accept-status`."
            )
        lines = [f"Accepted {len(r['accepted'])}: {', '.join(r['accepted']) or '-'}"]
        lines += [f"Left proposed {s['code']}: {s['reason']}" for s in r["skipped"]]
        return "\n".join(lines)

    emit(st, run, render)


@app.command("accept-status")
def accept_status(ctx: typer.Context, code: str, import_code: str) -> None:
    """Show the latest accept of the Import: status, progress and what was left proposed."""
    st = state(ctx)
    run = st.api.get(f"/incidents/{code}/imports/{import_code}/accept")
    emit(st, run, lambda r: f"{r['status']}: {r['done']} of {r['total']} claims accepted")


def await_accept(st: Any, path: str, run: dict[str, Any], timeout: int) -> dict[str, Any]:
    """Poll a queued accept, printing progress to stderr, until it succeeds or stops."""
    deadline = time.monotonic() + timeout
    last = -1
    while run["status"] in ("queued", "running"):
        if run["done"] != last:
            last = run["done"]
            typer.echo(f"Accepting: {run['done']} of {run['total']}", err=True)
        if time.monotonic() >= deadline:
            fail(f"The accept is still {run['status']}; check it with `imports accept-status`")
        time.sleep(POLL_SECONDS)
        run = st.api.get(path)
    if run["status"] == "failed":
        problems = "\n".join(f"  {p}" for p in run["problems"])
        fail(f"The accept stopped after {run['done']} of {run['total']} claims:\n{problems}")
    return run


@app.command()
def schema(ctx: typer.Context) -> None:
    """Print the JSON Schema of the current Import Bundle."""
    st = state(ctx)
    data = st.api.get("/import-bundle/schema")
    if not isinstance(data, dict):
        fail("Unexpected schema response")
    emit(st, data, lambda d: json.dumps(d, indent=2))
