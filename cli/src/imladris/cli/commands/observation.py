import hashlib
import json
import sys
import uuid
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="observation",
    help="Observations: what a source recorded, as validated OCSF 1.10.0 events",
    no_args_is_help=True,
)

INCIDENT = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")
BATCH_SIZE = 100
BATCH_BYTES = 4 * 1024 * 1024


def _rows(api: Any, path: str, params: dict[str, str]) -> list[dict[str, Any]]:
    rows: list[dict[str, Any]] = []
    cursor: dict[str, str] = {}
    while True:
        page = api.get(path, params={**params, **cursor})
        rows.extend(page["data"])
        if page["next_cursor"] is None:
            return rows
        cursor = {"cursor": page["next_cursor"]}


def _when(time: dict[str, Any]) -> str:
    """The time views show: shifted by a Clock-skew Correction when one applies, and marked."""
    earliest, latest = time["effective_earliest"], time["effective_latest"]
    mark = " (skew corrected)" if time["skew"] else ""
    if earliest is None and latest is None:
        return "time unknown"
    if earliest == latest:
        return utc(earliest) + mark
    return f"{utc(earliest) if earliest else '...'} to {utc(latest) if latest else '...'}{mark}"


def _stored(time: dict[str, Any]) -> str:
    earliest, latest = time["earliest"], time["latest"]
    if earliest == latest:
        return utc(earliest)
    return f"{utc(earliest) if earliest else '...'} to {utc(latest) if latest else '...'}"


def _title(o: dict[str, Any]) -> str:
    if o["purged"]:
        return "(content purged by an Administrator)"
    if o["content_withheld"]:
        return "(content withheld: Restricted Evidence)"
    return str(o["summary"] or o["class_name"] or o["kind"])


def _render_observation(o: dict[str, Any]) -> str:
    kind = (
        f"OCSF {o['ocsf_version']} {o['class_name']} ({o['class_uid']})"
        + (" DEPRECATED" if o["class_deprecated"] else "")
        if o["kind"] == "ocsf"
        else "other"
    )
    lines = [
        f"{o['reference']}  {kind}"
        + ("  RETRACTED" if o["retraction"] else "")
        + ("  PURGED" if o["purged"] else ""),
        f"Summary: {_title(o)}",
        f"Time: {_when(o['time'])}",
    ]
    t = o["time"]
    if t["skew"]:
        skew = t["skew"]
        lines.append(
            f"Stored time: {_stored(t)}; corrected by {skew['offset_seconds']} s "
            f"({skew['source']}: {skew['rationale']})"
        )
    if o["retraction"]:
        r = o["retraction"]
        replaced = f"; replaced by {r['replaced_by']}" if r["replaced_by"] else ""
        lines.append(f"Retracted by {r['retracted_by']}: {r['reason']}{replaced}")
    if t["source_timestamp"]:
        zone = t["source_timezone"]
        stated = (
            "" if zone is None else f" ({zone}, {'assumed' if t['timezone_assumed'] else 'stated'})"
        )
        lines.append(f"Source time: {t['source_timestamp']}{stated}")
    lines.append(f"Imported: {utc(t['imported_at'])}")
    lines.append(
        "Cites: " + ", ".join(f"{c['evidence_reference']} {c['reference']}" for c in o["evidence"])
    )
    if o["entities"]:
        lines.append(
            "About: "
            + ", ".join(
                f"{e['reference']} {e['name']}" + (f" ({e['role']})" if e["role"] else "")
                for e in o["entities"]
            )
        )
    tool = f"{o['tool']} {o['tool_version']}" if o["tool_version"] else o["tool"]
    run = f"  Run: {o['agent_run_id']}" if o["agent_run_id"] else ""
    lines.append(f"Provenance: {o['method']} by {tool}, submitted by {o['submitted_by']}{run}")
    if o["event"] is not None:
        lines += ["Event:", json.dumps(o["event"], indent=2)]
    if o["source_fields"] is not None:
        lines += ["Source fields:", json.dumps(o["source_fields"], indent=2)]
    return "\n".join(lines)


@app.command("list")
def list_(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    evidence: Annotated[
        str | None, typer.Option("--evidence", help="Only those citing this Evidence (EVD-1)")
    ] = None,
    entity: Annotated[
        str | None, typer.Option("--entity", help="Only those about this Entity (ENT-1)")
    ] = None,
    class_uid: Annotated[
        int | None, typer.Option("--class-uid", help="Only this OCSF class, such as 3002")
    ] = None,
) -> None:
    """List an Incident's Observations (without event or source fields), by reference."""
    st = state(ctx)
    params = {
        k: str(v)
        for k, v in {"evidence": evidence, "entity": entity, "class_uid": class_uid}.items()
        if v is not None
    }
    rows = _rows(st.api, f"/incidents/{incident}/observations", params)

    def render(observations: list[dict[str, Any]]) -> str:
        return table(
            [
                (
                    o["reference"],
                    o["class_name"] or "other",
                    _when(o["time"]),
                    ("[retracted] " if o["retraction"] else "") + _title(o)[:60],
                    ", ".join(c["evidence_reference"] for c in o["evidence"]),
                )
                for o in observations
            ],
            ["REFERENCE", "CLASS", "TIME", "SUMMARY", "EVIDENCE"],
        )

    emit(st, rows, render)


@app.command()
def show(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    observation: Annotated[str, typer.Argument(metavar="OBSERVATION", help="OBS-1 or id")],
) -> None:
    """Show one Observation with its event, source fields, time, citations and provenance."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{incident}/observations/{observation}"), _render_observation)


@app.command()
def retract(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    observation: Annotated[str, typer.Argument(metavar="OBSERVATION", help="OBS-1 or id")],
    reason: Annotated[str, typer.Option("--reason", help="Why it is wrong (required)")],
    replaced_by: Annotated[
        str | None,
        typer.Option("--replaced-by", help="The Observation that replaces it (OBS-2)"),
    ] = None,
) -> None:
    """Retract an Observation found to be wrong. It stays on record and still counts as stored.

    Submitting the same content again finds the retracted Observation (a duplicate), so submit
    the corrected one with different content and name it here with --replaced-by. Retracting
    again with the same reason and replacement is a no-op; a different one is refused.
    """
    st = state(ctx)
    body: dict[str, Any] = {"reason": reason}
    if replaced_by is not None:
        body["replaced_by"] = replaced_by
    emit(
        st,
        st.api.post(f"/incidents/{incident}/observations/{observation}/retraction", body),
        lambda r: (
            f"Retracted {r['observation']}: {r['reason']}"
            + (f" (replaced by {r['replaced_by']})" if r["replaced_by"] else "")
        ),
    )


def _problems(label: str, result: dict[str, Any]) -> list[str]:
    lines = [
        f"{label}: {pointer or '/'}: {message}"
        for pointer, messages in result["errors"].items()
        for message in messages
    ]
    lines += [f"{label}: warning {w['pointer']}: {w['message']}" for w in result["warnings"]]
    return lines


@app.command()
def add(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    file: Annotated[
        Path,
        typer.Argument(
            exists=True, dir_okay=False, help="JSON file with one Observation, or - for stdin"
        ),
    ],
) -> None:
    """Submit one Observation. The same content again is a duplicate, not stored twice."""
    st = state(ctx)
    item = _read_json(file)
    if not isinstance(item, dict):
        fail(f"{file} must hold one JSON object")
    key = _batch_key(incident, [item])
    result = st.api.request(
        "POST", f"/incidents/{incident}/observations", json=item, headers={"Idempotency-Key": key}
    )

    def render(r: dict[str, Any]) -> str:
        head = f"{r['observation']['reference']}  {r['status']}"
        return "\n".join([head, *_problems("item", r)])

    emit(st, result, render)


def _read_json(file: Path) -> Any:
    text = sys.stdin.read() if str(file) == "-" else file.read_text()
    try:
        return json.loads(text)
    except ValueError as error:
        fail(f"{file} is not valid JSON: {error}")


def _read_manifest(path: Path) -> list[dict[str, Any]]:
    """Items from a JSON list, `{"items": [...]}` or NDJSON (one item per line)."""
    text = path.read_text()
    if path.suffix.lower() in (".ndjson", ".jsonl"):
        items: list[Any] = []
        for number, line in enumerate(text.splitlines(), start=1):
            if line.strip():
                try:
                    items.append(json.loads(line))
                except ValueError as error:
                    fail(f"{path} line {number} is not valid JSON: {error}")
    else:
        try:
            loaded = json.loads(text)
        except ValueError as error:
            fail(f"{path} is not valid JSON: {error}")
        items = loaded["items"] if isinstance(loaded, dict) and "items" in loaded else loaded
    if not isinstance(items, list) or not all(isinstance(i, dict) for i in items):
        fail(f"{path} must hold a list of Observation objects")
    return items


def _batches(items: list[dict[str, Any]]) -> list[list[dict[str, Any]]]:
    """Consecutive batches of at most BATCH_SIZE items and BATCH_BYTES of JSON (PHP refuses 8M)."""
    batches: list[list[dict[str, Any]]] = []
    size = 0
    for item in items:
        length = len(json.dumps(item))
        if not batches or len(batches[-1]) >= BATCH_SIZE or size + length > BATCH_BYTES:
            batches.append([])
            size = 0
        batches[-1].append(item)
        size += length
    return batches


def _batch_key(incident: str, batch: list[dict[str, Any]]) -> str:
    """The same batch to the same Incident always gets the same key, so a re-run replays."""
    digest = hashlib.sha256(json.dumps(batch, sort_keys=True).encode()).hexdigest()
    return str(uuid.uuid5(uuid.NAMESPACE_URL, f"imladris-observation-import:{incident}:{digest}"))


@app.command("import")
def import_(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    manifest: Annotated[
        Path,
        typer.Argument(
            exists=True, dir_okay=False, help="Manifest: .json list or {items}, or .ndjson"
        ),
    ],
) -> None:
    """Import a manifest of Observations in batches of up to 100 items and 4 MiB. Safe to repeat.

    Each item is stored once whatever the key: content already stored is reported as a
    duplicate with its existing reference, and a batch resent whole replays the saved answer.
    Invalid items are listed with the JSON pointer and OCSF attribute; the rest are imported
    and the command exits 1.
    """
    st = state(ctx)
    items = _read_manifest(manifest)
    totals = {"created": 0, "duplicate": 0, "error": 0}
    problems: list[str] = []
    start = 0
    for batch in _batches(items):
        response = st.api.request(
            "POST",
            f"/incidents/{incident}/observations/bulk",
            json={"items": batch},
            headers={"Idempotency-Key": _batch_key(incident, batch)},
        )
        for result in response["results"]:
            totals[result["status"]] += 1
            problems += _problems(f"item {start + result['index'] + 1}", result)
        start += len(batch)

    summary = {"total": len(items), **totals, "problems": problems}

    def render(data: dict[str, Any]) -> str:
        head = (
            f"{data['total']} items: {totals['created']} created, {totals['duplicate']} already "
            f"stored, {totals['error']} invalid"
        )
        return "\n".join([head, *data["problems"]])

    emit(st, summary, render)
    if totals["error"]:
        raise typer.Exit(1)
