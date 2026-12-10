import hashlib
import sys
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import credentials_path, fail
from imladris.cli.output import State, emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="evidence",
    help="Register and upload Evidence Items, and check their integrity",
    no_args_is_help=True,
)

INCIDENT = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")
SOURCE = Annotated[str, typer.Option("--source", help="Where it came from, such as a hostname")]
COLLECTOR = Annotated[str, typer.Option("--collector", help="Who collected it")]
ACQUIRED = Annotated[
    str, typer.Option("--acquired-at", help="When it was acquired, ISO 8601 (2026-12-08T09:30:00Z)")
]
ORIGINAL_PATH = Annotated[
    str | None, typer.Option("--original-path", help="Path it had at the source")
]
RESTRICTED = Annotated[
    bool,
    typer.Option(
        "--restricted", help="Only holders of evidence.read_restricted may read the bytes"
    ),
]
DERIVED_FROM = Annotated[
    str | None,
    typer.Option(
        "--derived-from", help="Evidence reference (EVD-1) of the Item this one was made from"
    ),
]
TRACK = Annotated[
    str | None,
    typer.Option(
        "--track",
        help="Timeline track (attacker, exfiltration, defender, remediation, investigation) "
        "that Observations citing this source default to",
    ),
]
NO_WAIT = Annotated[bool, typer.Option("--no-wait", help="Return once registered or uploaded")]
TIMEOUT = Annotated[int, typer.Option("--timeout", help="Seconds to wait for verification")]

FINAL = ("stored", "failed", "purged")
POLL_SECONDS = 2
CHUNK = 8 * 1024 * 1024


def short(digest: str | None) -> str:
    return digest[:12] if digest else "-"


def _withheld(value: Any) -> Any:
    return "(withheld)" if value is None else value


def _render_item(item: dict[str, Any]) -> str:
    lines = [
        f"{item['reference']}  {item['state']}",
        f"Source: {item['source']}  Path: {_withheld(item['original_path'])}",
        f"Access: {item['sensitivity']}"
        + (f"  Derived from: {item['derived_from']}" if item["derived_from"] else ""),
        f"Collector: {_withheld(item['collector'])}  Acquired: {utc(item['acquired_at'])}",
        f"Claimed: {_withheld(item['claimed_sha256'])} ({item['claimed_size']} bytes)",
    ]
    if item["metadata_withheld"]:
        lines.append(
            "Restricted: path, collector, source URI and digests are withheld "
            "without evidence.read_restricted"
        )
    if item["stored_sha256"]:
        lines.append(f"Stored:  {item['stored_sha256']} ({item['stored_size']} bytes)")
    if item["found_sha256"]:
        lines.append(f"Found:   {item['found_sha256']} ({item['found_size']} bytes)")
    if item["failure"]:
        lines.append(f"Failure: {item['failure']}")
    if item["shared_with"]:
        lines.append(f"Same bytes as: {', '.join(item['shared_with'])}")
    return "\n".join(lines)


def _digest(path: Path) -> tuple[str, int]:
    hasher, size = hashlib.sha256(), 0
    with path.open("rb") as f:
        while chunk := f.read(CHUNK):
            hasher.update(chunk)
            size += len(chunk)
    return hasher.hexdigest(), size


def _classification(
    restricted: bool, derived_from: str | None, track: str | None = None
) -> dict[str, str]:
    body = {"sensitivity": "restricted"} if restricted else {}
    body |= {"derived_from": derived_from} if derived_from else {}
    return body | ({"track": track} if track else {})


def _idempotency_key(attempt: int, *parts: str) -> str:
    # The server replays a key's first 2xx answer, so a retry after a failed Item needs a new key.
    seed = "|".join(parts) + (f"|attempt-{attempt}" if attempt else "")
    return "cli-evidence-" + hashlib.sha256(seed.encode()).hexdigest()


def _state_file(incident: str, sha256: str, path: str) -> Path:
    name = hashlib.sha256(f"{incident}|{sha256}|{path}".encode()).hexdigest()[:32]
    return credentials_path().parent / "uploads" / f"{name}.json"


def _attempts(saved: Path) -> int:
    marker = saved.with_suffix(".attempts")
    return int(marker.read_text()) if marker.exists() else 0


def _next_attempt(saved: Path) -> None:
    saved.parent.mkdir(parents=True, exist_ok=True)
    saved.with_suffix(".attempts").write_text(str(_attempts(saved) + 1))


def _resume(st: State, base: str, saved: Path) -> dict[str, Any] | None:
    """The Item a rerun resumes, or None to register afresh (a failed Item starts a new attempt)."""
    if not saved.exists():
        return None
    item: dict[str, Any] = st.api.get(f"{base}/{saved.read_text().strip()}")
    if item["state"] == "failed":
        _next_attempt(saved)
        saved.unlink()
        return None
    return item


def _wait(st: State, base: str, reference: str, timeout: int, saved: Path) -> None:
    waited = 0
    while True:
        item = st.api.get(f"{base}/{reference}")
        if item["state"] in FINAL:
            break
        if waited >= timeout:
            fail(f"{reference} is still {item['state']} after {timeout}s; see `evidence show`.")
        st.sleep(POLL_SECONDS)
        waited += POLL_SECONDS
    if item["state"] == "failed":
        _next_attempt(saved)
        found = f"found {item['found_sha256']} ({item['found_size']} bytes)"
        claim = f"claimed {item['claimed_sha256']} ({item['claimed_size']} bytes)"
        fail(f"{reference} failed verification: {item['failure']}\n  {claim}\n  {found}")
    emit(st, item, lambda i: f"{i['reference']} stored  sha256 {_withheld(i['stored_sha256'])}")


def _put_parts(st: State, base: str, reference: str, file: Path, plan: dict[str, Any]) -> None:
    offset_unit = plan["part_size"]
    with st.parts_factory() as http, file.open("rb") as f:
        refreshed = False
        queue = list(plan["parts"])
        while queue:
            part = queue.pop(0)
            f.seek((part["number"] - 1) * offset_unit)
            data = f.read(part["size"])
            response = http.put(part["url"], content=data)
            if response.status_code == 403 and not refreshed:
                # Presigned URLs expire; ask once for fresh ones for what is left.
                refreshed = True
                queue = st.api.get(f"{base}/{reference}/upload")["parts"]
                continue
            if response.is_error:
                fail(
                    f"Part {part['number']} was refused by the object store: {response.status_code}"
                )


def _register_and_finish(
    st: State, base: str, item: dict[str, Any], wait: bool, timeout: int, saved: Path
) -> None:
    if not wait:
        emit(st, item, lambda i: f"Registered {i['reference']} ({i['state']})")
        return
    _wait(st, base, item["reference"], timeout, saved)


@app.command("list")
def list_(ctx: typer.Context, incident: Annotated[str, INCIDENT]) -> None:
    """List an Incident's Evidence Items."""
    st = state(ctx)
    rows = all_rows(st.api, f"/incidents/{incident}/evidence")

    def render(items: list[dict[str, Any]]) -> str:
        return table(
            [
                (
                    i["reference"],
                    i["state"],
                    i["sensitivity"],
                    i["source"],
                    _withheld(i["original_path"]),
                    short(i["stored_sha256"] or i["claimed_sha256"]),
                    i["claimed_size"],
                )
                for i in items
            ],
            ["REFERENCE", "STATE", "ACCESS", "SOURCE", "PATH", "SHA-256", "BYTES"],
        )

    emit(st, rows, render)


@app.command()
def show(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    evidence: Annotated[str, typer.Argument(metavar="EVIDENCE", help="Evidence reference (EVD-1)")],
) -> None:
    """Show an Evidence Item: provenance, claim and integrity."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{incident}/evidence/{evidence}"), _render_item)


@app.command()
def upload(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, readable=True)],
    source: SOURCE,
    collector: COLLECTOR,
    acquired_at: ACQUIRED,
    original_path: ORIGINAL_PATH = None,
    sha256: Annotated[
        str | None,
        typer.Option("--sha256", help="Claimed digest; computed from the file if omitted"),
    ] = None,
    restricted: RESTRICTED = False,
    derived_from: DERIVED_FROM = None,
    track: TRACK = None,
    no_wait: NO_WAIT = False,
    timeout: TIMEOUT = 600,
) -> None:
    """Upload a file as Evidence; rerun with the same arguments to resume an interrupted upload."""
    st = state(ctx)
    path = str(original_path or file.resolve())
    digest, size = _digest(file)
    if sha256 is not None and sha256.lower() != digest:
        fail(f"The file's SHA-256 is {digest}, not the {sha256} you claimed.")
    base = f"/incidents/{incident}/evidence"
    saved = _state_file(incident, digest, f"{source}|{path}")
    saved.parent.mkdir(parents=True, exist_ok=True)

    item = _resume(st, base, saved)
    if item is not None:
        plan = (
            st.api.get(f"{base}/{item['reference']}/upload")
            if item["state"] in ("registered", "uploading")
            else None
        )
    else:
        body = {
            "source": source,
            "original_path": path,
            "collector": collector,
            "acquired_at": acquired_at,
            "sha256": digest,
            "size": size,
            **_classification(restricted, derived_from, track),
        }
        key = _idempotency_key(
            _attempts(saved),
            incident,
            digest,
            path,
            source,
            *_classification(restricted, derived_from, track).values(),
        )
        registered = st.api.request("POST", base, json=body, headers={"Idempotency-Key": key})
        item, plan = registered["item"], registered["upload"]
        saved.write_text(item["reference"])

    if plan is not None:
        _put_parts(st, base, item["reference"], file, plan)
        item = st.api.post(f"{base}/{item['reference']}/complete", {})
    if not no_wait:
        saved.unlink(missing_ok=True)
    _register_and_finish(st, base, item, not no_wait, timeout, saved)


@app.command("register-uri")
def register_uri(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    uri: Annotated[str, typer.Argument(help="s3://bucket/key in a bucket the server allows")],
    source: SOURCE,
    collector: COLLECTOR,
    acquired_at: ACQUIRED,
    sha256: Annotated[str, typer.Option("--sha256", help="Claimed digest")],
    size: Annotated[int, typer.Option("--size", help="Claimed size in bytes")],
    original_path: ORIGINAL_PATH = None,
    restricted: RESTRICTED = False,
    derived_from: DERIVED_FROM = None,
    track: TRACK = None,
    no_wait: NO_WAIT = False,
    timeout: TIMEOUT = 600,
) -> None:
    """Register an object already in S3; the server copies and verifies it."""
    st = state(ctx)
    base = f"/incidents/{incident}/evidence"
    body = {
        "uri": uri,
        "source": source,
        "original_path": original_path or uri,
        "collector": collector,
        "acquired_at": acquired_at,
        "sha256": sha256.lower(),
        "size": size,
        **_classification(restricted, derived_from, track),
    }
    saved = _state_file(incident, sha256.lower(), f"{source}|{uri}")
    saved.parent.mkdir(parents=True, exist_ok=True)
    item = _resume(st, base, saved)
    if item is None:
        key = _idempotency_key(
            _attempts(saved),
            incident,
            sha256.lower(),
            uri,
            source,
            *_classification(restricted, derived_from, track).values(),
        )
        item = st.api.request("POST", f"{base}/by-uri", json=body, headers={"Idempotency-Key": key})
        saved.write_text(item["reference"])
    if not no_wait:
        saved.unlink(missing_ok=True)
    _register_and_finish(st, base, item, not no_wait, timeout, saved)


@app.command()
def read(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    evidence: Annotated[str, typer.Argument(metavar="EVIDENCE", help="Evidence reference (EVD-1)")],
    bytes_: Annotated[
        str | None,
        typer.Option("--bytes", help="Byte range first-last, from 0, inclusive (0-99)"),
    ] = None,
    lines: Annotated[
        str | None,
        typer.Option("--lines", help="Line range first-last, from 1, inclusive (10-20)"),
    ] = None,
    output: Annotated[
        Path | None, typer.Option("--output", "-o", help="Write to this file, not stdout")
    ] = None,
) -> None:
    """Read a byte or line range of a stored Item. Reading Restricted bytes is logged."""
    if (bytes_ is None) == (lines is None):
        fail("Give exactly one of --bytes or --lines.")
    kind, span = ("bytes", bytes_) if bytes_ is not None else ("lines", lines)
    st = state(ctx)
    content = st.api.get(
        f"/incidents/{incident}/evidence/{evidence}/content", params={kind: span}, raw=True
    )
    if output is not None:
        output.write_bytes(content)
        return
    sys.stdout.buffer.write(content)
    sys.stdout.buffer.flush()
