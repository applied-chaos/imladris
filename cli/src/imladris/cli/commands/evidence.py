import hashlib
from datetime import UTC, datetime
from enum import StrEnum
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.options import (
    Excerpt,
    Locator,
    Stance,
    StanceOption,
    citation_body,
    incident_path,
)
from imladris.cli.output import State, emit, state, table, utc

app = typer.Typer(
    name="evidence",
    help="Evidence: immutable items with provenance and a Chain of Custody",
    no_args_is_help=True,
)


class EvidenceType(StrEnum):
    FILE = "file"
    LOG_EXTRACT = "log_extract"
    COMMAND_OUTPUT = "command_output"
    SCREENSHOT = "screenshot"
    WRITTEN_OBSERVATION = "written_observation"


class UploadPath(StrEnum):
    INLINE = "inline"
    MULTIPART = "multipart"


class Handover(StrEnum):
    TRANSFERRED = "transferred"
    EXPORTED = "exported"


Title = Annotated[str, typer.Option(help="Short title")]
Kind = Annotated[EvidenceType, typer.Option("--type", help="What kind of item this is")]
Description = Annotated[str, typer.Option(help="Longer description")]
Source = Annotated[str, typer.Option("--source", help="Source system: where it was taken from")]
Method = Annotated[str, typer.Option("--method", help="How it was collected")]
CollectedAt = Annotated[
    datetime | None,
    typer.Option(help="When it was collected, with a timezone (default: now, UTC)"),
]
CollectedBy = Annotated[str | None, typer.Option(help="Collector's username (default: you)")]
Supersedes = Annotated[str | None, typer.Option(help="Code of the Evidence this replaces")]
RestrictTo = Annotated[
    list[str] | None,
    typer.Option(
        "--restrict-to",
        help="Restrict the content to this named member (repeat for more; you are always named)",
    ),
]


def sha256_of(path: Path) -> tuple[str, int]:
    digest = hashlib.sha256()
    size = 0
    with path.open("rb") as fh:
        while chunk := fh.read(1024 * 1024):
            digest.update(chunk)
            size += len(chunk)
    return digest.hexdigest(), size


def _upload(st: State, code: str, file: Path, fields: dict[str, Any]) -> dict[str, Any]:
    """Upload through the path the server names for this file's size."""
    sha, size = sha256_of(file)
    policy = st.api.get("/evidence/upload-policy", params={"size_bytes": size})
    if UploadPath(policy["path"]) is UploadPath.INLINE:
        with file.open("rb") as fh:
            created: dict[str, Any] = st.api.upload(
                _base(code), fields | {"sha256": sha}, file.name, fh
            )
        return created
    begun = st.api.post(
        f"{_base(code)}/uploads",
        fields | {"sha256": sha, "size_bytes": size, "filename": file.name},
    )
    parts = []
    with file.open("rb") as fh:
        for part in begun["parts"]:
            etag = st.api.put_part(part["url"], fh.read(begun["part_bytes"]))
            parts.append({"number": part["number"], "etag": etag})
    completed: dict[str, Any] = st.api.post(
        f"{_base(code)}/{begun['evidence']['code']}/complete", {"parts": parts}
    )
    return completed


def _collected_at(value: datetime | None) -> str:
    if value is None:
        return datetime.now(UTC).isoformat()
    if value.tzinfo is None:
        fail("--collected-at needs a timezone, e.g. 2026-11-29T01:12:00Z")
    return value.isoformat()


def _meta(
    title: str,
    kind: EvidenceType,
    description: str,
    source: str,
    method: str,
    collected_at: datetime | None,
    collected_by: str | None,
    supersedes: str | None,
    restrict_to: list[str] | None = None,
) -> dict[str, Any]:
    meta: dict[str, Any] = {
        "title": title,
        "type": kind,
        "description": description,
        "source_system": source,
        "collection_method": method,
        "collected_at": _collected_at(collected_at),
    }
    if collected_by:
        meta["collected_by"] = collected_by
    if supersedes:
        meta["supersedes"] = supersedes
    if restrict_to:
        meta["restricted_to"] = restrict_to
    return meta


def _short(sha: str) -> str:
    return f"{sha[:6]}…{sha[-4:]}"


def _size(n: int) -> str:
    value = float(n)
    for unit in ("B", "KB", "MB", "GB"):
        if value < 1000 or unit == "GB":
            return f"{value:.0f} {unit}" if unit == "B" else f"{value:.1f} {unit}"
        value /= 1000
    raise AssertionError


def _render_list(items: list[dict[str, Any]]) -> str:
    rows = [
        (
            e["code"],
            e["title"] if e.get("view", "full") == "full" else "Restricted, content hidden",
            e["type"] if e.get("view", "full") == "full" else "restricted",
            _size(e["size_bytes"]),
            _short(e["sha256"]),
            utc(e["collected_at"]),
            e["collected_by"],
        )
        for e in items
    ]
    return table(rows, ["CODE", "TITLE", "TYPE", "SIZE", "SHA256", "COLLECTED AT", "COLLECTED BY"])


def _render_restricted(e: dict[str, Any]) -> str:
    lines = [
        ("Evidence", f"{e['code']}  Restricted: content hidden, you are not a named member"),
        ("sha256", e["sha256"]),
        ("Size", f"{e['size_bytes']:,} bytes ({_size(e['size_bytes'])})"),
        ("Collected", f"{utc(e['collected_at'])} by {e['collected_by']}"),
        ("Ask a Lead", ", ".join(e["leads"]) or "none"),
        ("Named", ", ".join(e["named_members"]) or "not shown to you"),
        *_links(e),
        ("Custody entries", str(e["custody_entries"])),
    ]
    return "\n".join(f"{k:<16}{v}" for k, v in lines)


def _links(e: dict[str, Any]) -> list[tuple[str, str]]:
    return [
        (label, text)
        for label, text in (
            ("Redacted from", e.get("redacted_from") or ""),
            ("Redacted copies", ", ".join(e.get("redacted_copies", []))),
        )
        if text
    ]


def _render_one(e: dict[str, Any]) -> str:
    if e.get("view") == "restricted":
        return _render_restricted(e)
    supersession = []
    if e["supersedes"]:
        supersession.append(f"supersedes {e['supersedes']}")
    if e["superseded_by"]:
        supersession.append(f"superseded by {', '.join(e['superseded_by'])}")
    where = e.get("external_location") or "stored by imladris"
    lines = [
        ("Evidence", f"{e['code']}  {e['title']}"),
        ("Type", e["type"]),
        ("sha256", e["sha256"]),
        ("Size", f"{e['size_bytes']:,} bytes ({_size(e['size_bytes'])})"),
        ("Filename", e["filename"] or "none"),
        ("Held", where),
        ("Source", e["source_system"] or "not recorded"),
        ("Method", e["collection_method"] or "not recorded"),
        ("Collected", f"{utc(e['collected_at'])} by {e['collected_by']}"),
        ("Saved", f"{utc(e['saved_at'])} by {e.get('saved_by', e['collected_by'])}"),
        *([("Status", e["status"])] if e.get("status", "registered") != "registered" else []),
        ("Supersession", "; ".join(supersession) or "none"),
        *_links(e),
        (
            "Access",
            f"Restricted to {', '.join(e['named_members'])}"
            if e.get("restricted")
            else "All members",
        ),
        ("Custody entries", str(e["custody_entries"])),
    ]
    return "\n".join(f"{k:<16}{v}" for k, v in lines)


def _render_custody(entries: list[dict[str, Any]]) -> str:
    rows = [
        (
            n["number"],
            utc(n["occurred_at"]),
            n["action"],
            n["by"],
            n["detail"] + ("  [hash verified]" if n["hash_verified"] else ""),
        )
        for n in entries
    ]
    return table(rows, ["NO.", "WHEN", "ACTION", "BY", "DETAIL"])


def _base(code: str) -> str:
    return incident_path(code, "evidence")


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    kind: Annotated[EvidenceType | None, typer.Option("--type")] = None,
    collected_by: Annotated[str | None, typer.Option()] = None,
) -> None:
    """List an Incident's Evidence, newest first."""
    st = state(ctx)
    params = {k: v for k, v in {"type": kind, "collected_by": collected_by}.items() if v}
    emit(st, st.api.get(_base(code), params=params), _render_list)


@app.command()
def show(ctx: typer.Context, code: str, evidence: str) -> None:
    """Show one item's hash, provenance and supersession."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{evidence}"), _render_one)


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, readable=True)],
    title: Title,
    source: Source,
    method: Method,
    kind: Kind = EvidenceType.FILE,
    description: Description = "",
    collected_at: CollectedAt = None,
    collected_by: CollectedBy = None,
    supersedes: Supersedes = None,
    restrict_to: RestrictTo = None,
) -> None:
    """Upload a file. It is hashed here first and the server confirms the hash.

    Large files go straight to storage in parts and stay pending until verified.
    """
    st = state(ctx)
    fields = _meta(
        title,
        kind,
        description,
        source,
        method,
        collected_at,
        collected_by,
        supersedes,
        restrict_to,
    )
    emit(st, _upload(st, code, file, fields), _render_one)


@app.command()
def register(
    ctx: typer.Context,
    code: str,
    sha256: Annotated[str, typer.Option(help="SHA-256 of the item (64 hex characters)")],
    size: Annotated[int, typer.Option(help="Size in bytes")],
    location: Annotated[str, typer.Option(help="Where the item is held, outside imladris")],
    title: Title,
    source: Source,
    method: Method,
    kind: Kind = EvidenceType.FILE,
    filename: Annotated[str | None, typer.Option()] = None,
    description: Description = "",
    collected_at: CollectedAt = None,
    collected_by: CollectedBy = None,
    supersedes: Supersedes = None,
    restrict_to: RestrictTo = None,
) -> None:
    """Register a large item by hash and external location, without uploading it."""
    st = state(ctx)
    body: dict[str, Any] = _meta(
        title,
        kind,
        description,
        source,
        method,
        collected_at,
        collected_by,
        supersedes,
        restrict_to,
    ) | {"sha256": sha256.lower(), "size_bytes": size, "external_location": location}
    if filename:
        body["filename"] = filename
    emit(st, st.api.post(f"{_base(code)}/register", body), _render_one)


@app.command()
def restrict(
    ctx: typer.Context,
    code: str,
    evidence: str,
    to: Annotated[list[str], typer.Option("--to", help="A named member; repeat for more")],
) -> None:
    """Restrict the content to exactly these named members (Lead only)."""
    st = state(ctx)
    emit(
        st,
        st.api.put(f"{_base(code)}/{evidence}/restriction", {"named_members": to}),
        _render_one,
    )


@app.command()
def unrestrict(ctx: typer.Context, code: str, evidence: str) -> None:
    """Make the content visible to every member again (Lead only)."""
    st = state(ctx)
    emit(st, st.api.delete(f"{_base(code)}/{evidence}/restriction"), _render_one)


@app.command()
def redact(
    ctx: typer.Context,
    code: str,
    evidence: str,
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, readable=True)],
    title: Title,
    source: Source,
    method: Method,
    kind: Kind = EvidenceType.FILE,
    description: Description = "",
    collected_at: CollectedAt = None,
    collected_by: CollectedBy = None,
    restrict_to: RestrictTo = None,
) -> None:
    """Upload a copy with sensitive content removed as a new item, redacted from the original."""
    st = state(ctx)
    fields = _meta(
        title,
        kind,
        description,
        source,
        method,
        collected_at,
        collected_by,
        None,
        restrict_to,
    )
    with file.open("rb") as fh:
        created = st.api.upload(f"{_base(code)}/{evidence}/redactions", fields, file.name, fh)
    emit(st, created, _render_one)


@app.command()
def download(
    ctx: typer.Context,
    code: str,
    evidence: str,
    output: Annotated[
        Path | None, typer.Option(help="File to write (default: ./<EV-code>)")
    ] = None,
) -> None:
    """Download the original bytes (recorded as an access in the Chain of Custody)."""
    st = state(ctx)
    meta = st.api.get(f"{_base(code)}/{evidence}")
    target = output or Path(f"{evidence}-{meta.get('filename') or 'content'}")
    target.write_bytes(st.api.download(f"{_base(code)}/{evidence}/content"))
    if not st.as_json:
        typer.echo(f"Wrote {target}")


@app.command()
def custody(ctx: typer.Context, code: str, evidence: str) -> None:
    """Show the Chain of Custody, oldest first."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{evidence}/custody"), _render_custody)


def _handover(
    ctx: typer.Context,
    action: Handover,
    code: str,
    evidence: str,
    detail: str,
    file: Path | None,
) -> None:
    st = state(ctx)
    body: dict[str, str] = {"action": action, "detail": detail}
    if file is not None:
        body["sha256"] = sha256_of(file)[0]
    emit(st, st.api.post(f"{_base(code)}/{evidence}/custody", body), _render_custody)


Detail = Annotated[str, typer.Option(help="Reason, recipient or route")]
Copy = Annotated[
    Path | None,
    typer.Option(
        "--file", exists=True, dir_okay=False, help="The copy handed over; its hash is checked"
    ),
]


@app.command()
def transfer(
    ctx: typer.Context, code: str, evidence: str, detail: Detail, file: Copy = None
) -> None:
    """Record that the item was transferred to someone."""
    _handover(ctx, Handover.TRANSFERRED, code, evidence, detail, file)


@app.command("export")
def export_(
    ctx: typer.Context, code: str, evidence: str, detail: Detail, file: Copy = None
) -> None:
    """Record that the item was exported from imladris."""
    _handover(ctx, Handover.EXPORTED, code, evidence, detail, file)


@app.command()
def verify(ctx: typer.Context, code: str, evidence: str) -> None:
    """Re-hash the stored bytes and compare with the recorded SHA-256."""
    st = state(ctx)
    result = st.api.post(f"{_base(code)}/{evidence}/verify", {})
    queued = result.get("status") == "queued"
    emit(
        st,
        result,
        lambda r: (
            "Verification queued; the outcome will appear in the Chain of Custody"
            if queued
            else f"sha256 {r['sha256']}\n"
            + ("matches the recorded hash" if r["matches"] else "DOES NOT MATCH the recorded hash")
        ),
    )
    if not queued and not result["matches"]:
        raise typer.Exit(2)


@app.command("cited-by")
def cited_by(ctx: typer.Context, code: str, evidence: str) -> None:
    """List the claims that cite an item of Evidence."""
    st = state(ctx)
    rows = st.api.get(f"{_base(code)}/{evidence}/cited-by")
    emit(
        st,
        rows,
        lambda items: table(
            [
                (c["claim"], c["summary"], c["stance"], c["locator"] or "-", c["review_state"])
                for c in items
            ],
            ["CLAIM", "SUMMARY", "STANCE", "LOCATOR", "REVIEW STATE"],
        ),
    )


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    evidence: str,
    claim: Annotated[str, typer.Argument(help="Code of a Relationship, Finding, Verdict, ...")],
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite an item of Evidence for an existing claim."""
    st = state(ctx)
    body = citation_body("claim", claim, stance, locator, excerpt)
    made = st.api.post(f"{_base(code)}/{evidence}/cite", body)
    emit(st, made, lambda c: f"{c['claim']} now cites {evidence} ({c['stance']})")
