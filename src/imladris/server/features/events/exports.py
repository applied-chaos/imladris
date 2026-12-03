"""Renderers for the Timeline exports: filtered Timeline in, file bytes out."""

import csv
import io
import json
import re
import uuid
from dataclasses import dataclass
from datetime import UTC, datetime
from pathlib import Path
from typing import Any

from fpdf import FPDF
from fpdf.enums import XPos, YPos

from imladris.server.features.events.models import ExportFormat
from imladris.server.features.events.schemas import COLUMNS, EventOut, ExportIn, TimelineOut

_NUMBER = re.compile(r"^[+-]?\d+(\.\d+)?$")
EXTENSION_SCHEMA = "https://imladris.invalid/stix/extensions/event-1.0.0.json"
_STIX_NS = uuid.UUID("6f1d6f3e-4b0c-5f0a-9d58-2a9c0f1d0a11")


@dataclass(frozen=True)
class Rendered:
    content: bytes
    media_type: str
    extension: str


@dataclass(frozen=True)
class ExportContext:
    incident_code: str
    incident_title: str
    generated_at: datetime
    generated_by: str
    filter_text: str
    options: ExportIn
    citations: dict[str, list[dict[str, str]]]


def iso(value: datetime) -> str:
    return value.astimezone(UTC).strftime("%Y-%m-%dT%H:%M:%SZ")


def _plain(value: datetime) -> str:
    return value.astimezone(UTC).strftime("%Y-%m-%d %H:%M:%S")


def _time(e: EventOut) -> str:
    return f"{iso(e.time)}/{iso(e.end_time)}" if e.end_time else iso(e.time)


def _cites(ctx: ExportContext, e: EventOut) -> str:
    if not ctx.options.include_citations:
        return str(e.citation_count)
    return "; ".join(f"{c['evidence']} sha256:{c['sha256']}" for c in ctx.citations.get(e.code, []))


def _cell(ctx: ExportContext, e: EventOut, key: str) -> str:
    refs = {"host": e.hosts, "user_account": e.user_accounts}
    match key:
        case "time":
            return _time(e)
        case "precision":
            return e.precision.value
        case "event":
            return e.code
        case "description":
            return e.description
        case "host" | "user_account":
            return "; ".join(f"{r.code} {r.name}" for r in refs[key])
        case "threat_actor":
            return "; ".join(e.threat_actors)
        case "attack_pattern":
            return "; ".join(e.attack_patterns)
        case "author":
            return e.author
        case "recorded_at":
            return iso(e.recorded_at)
        case "citations":
            return _cites(ctx, e)
        case "review_state":
            return e.review_state.value
        case "import":
            return e.import_code or ""
    raise ValueError(key)


def _safe(text: str) -> str:
    """Stop spreadsheets reading analyst-written text as a formula."""
    if text and text[0] in "=+-@\t\r" and not _NUMBER.match(text):
        return "'" + text
    return text


_ORIGINAL_HEADERS = [
    "Recorded time (UTC, no skew)",
    "Skew (seconds)",
    "Original timestamp",
    "Source zone",
]


def _original(e: EventOut) -> list[str]:
    return [
        iso(e.recorded_time),
        str(e.skew.offset_seconds if e.skew else 0),
        e.original_timestamp,
        e.source_zone,
    ]


def render_csv(ctx: ExportContext, tl: TimelineOut) -> Rendered:
    keys = [c.key for c in tl.columns]
    out = io.StringIO(newline="")
    writer = csv.writer(out, lineterminator="\r\n")
    writer.writerow(
        [COLUMNS[k] for k in keys] + (_ORIGINAL_HEADERS if ctx.options.include_original else [])
    )
    for e in tl.events:
        row = [_cell(ctx, e, k) for k in keys]
        if ctx.options.include_original:
            row += _original(e)
        writer.writerow([_safe(c) for c in row])
    return Rendered(out.getvalue().encode(), "text/csv; charset=utf-8", "csv")


def _record(ctx: ExportContext, e: EventOut) -> dict[str, Any]:
    return {
        "code": e.code,
        "kind": e.kind.value,
        "description": e.description,
        "time": iso(e.time),
        "end_time": iso(e.end_time) if e.end_time else None,
        "recorded_time": iso(e.recorded_time),
        "precision": e.precision.value,
        "original_timestamp": e.original_timestamp,
        "source_zone": e.source_zone,
        "clock_skew": e.skew
        and {
            "host": e.skew.host.code,
            "offset_seconds": e.skew.offset_seconds,
            "evidence": e.skew.evidence,
        },
        "observations": [r.model_dump() for r in e.observations],
        "threat_actors": e.threat_actors,
        "attack_patterns": e.attack_patterns,
        "author": e.author,
        "recorded_at": iso(e.recorded_at),
        "review_state": e.review_state.value,
        "import": e.import_code,
        "citations": ctx.citations.get(e.code, []),
    }


def _header(ctx: ExportContext, tl: TimelineOut) -> dict[str, Any]:
    return {
        "incident": {"code": ctx.incident_code, "title": ctx.incident_title},
        "generated_at": iso(ctx.generated_at),
        "generated_by": ctx.generated_by,
        "filter": ctx.options.filters.model_dump(mode="json"),
        "columns": [c.key for c in tl.columns],
        "matched": tl.matched,
        "total": tl.total,
    }


def render_json(ctx: ExportContext, tl: TimelineOut) -> Rendered:
    doc = {**_header(ctx, tl), "events": [_record(ctx, e) for e in tl.events]}
    return Rendered(json.dumps(doc, indent=2).encode(), "application/json", "json")


def _sid(kind: str, name: str) -> str:
    return f"{kind}--{uuid.uuid5(_STIX_NS, f'{kind}:{name}')}"


def render_stix(ctx: ExportContext, tl: TimelineOut) -> Rendered:
    """STIX 2.1 bundle; Events are `x-imladris-event` objects under an extension (ADR 0008)."""
    stamp = iso(ctx.generated_at)
    base = {"spec_version": "2.1", "created": stamp, "modified": stamp}
    incident_id = _sid("incident", ctx.incident_code)
    maker_id = _sid("identity", "imladris")
    definition_id = _sid("extension-definition", "imladris-event")
    objects: list[dict[str, Any]] = [
        {
            "type": "incident",
            "id": incident_id,
            "name": ctx.incident_code,
            **base,
            "description": ctx.incident_title,
        },
        {
            "type": "identity",
            "id": maker_id,
            "name": "imladris",
            "identity_class": "system",
            **base,
        },
        {
            "type": "extension-definition",
            "id": definition_id,
            "created_by_ref": maker_id,
            "name": "imladris Event",
            "description": "A Timeline Event with Clock Skew, Review State and Citations.",
            "schema": EXTENSION_SCHEMA,
            "version": "1.0.0",
            "extension_types": ["new-sdo"],
            **base,
        },
    ]
    seen: set[str] = {incident_id, maker_id, definition_id}

    def add(obj: dict[str, Any]) -> str:
        if obj["id"] not in seen:
            seen.add(obj["id"])
            objects.append(obj)
        return str(obj["id"])

    for e in tl.events:
        author = add(
            {
                "type": "identity",
                "id": _sid("identity", e.author),
                "name": e.author,
                "identity_class": "individual",
                **base,
            }
        )
        event_id = _sid("x-imladris-event", f"{ctx.incident_code}:{e.code}")
        event: dict[str, Any] = {
            "type": "x-imladris-event",
            "id": event_id,
            **base,
            "extensions": {definition_id: {"extension_type": "new-sdo"}},
            "created_by_ref": author,
            "name": e.code,
            "description": e.description,
            "first_observed": iso(e.time),
            "last_observed": iso(e.end_time or e.time),
            "x_imladris_kind": e.kind.value,
            "x_imladris_precision": e.precision.value,
            "x_imladris_original_timestamp": e.original_timestamp,
            "x_imladris_source_zone": e.source_zone,
            "x_imladris_clock_skew_seconds": e.skew.offset_seconds if e.skew else 0,
            "x_imladris_review_state": e.review_state.value,
            "x_imladris_observations": [r.code for r in e.observations],
            "x_imladris_citations": ctx.citations.get(e.code, []),
        }
        objects.append(event)
        seen.add(event_id)
        add(
            {
                "type": "relationship",
                "id": _sid("relationship", f"{event_id}:{incident_id}"),
                "relationship_type": "related-to",
                "source_ref": event_id,
                "target_ref": incident_id,
                **base,
            }
        )
        for kind, names in (
            ("threat-actor", e.threat_actors),
            ("attack-pattern", e.attack_patterns),
        ):
            for name in names:
                target = add({"type": kind, "id": _sid(kind, name), "name": name, **base})
                add(
                    {
                        "type": "relationship",
                        "id": _sid("relationship", f"{event_id}:{target}"),
                        "relationship_type": "related-to",
                        "source_ref": event_id,
                        "target_ref": target,
                        **base,
                    }
                )
    bundle = {
        "type": "bundle",
        "id": _sid("bundle", f"{ctx.incident_code}:{stamp}"),
        "objects": objects,
    }
    return Rendered(
        json.dumps(bundle, indent=2).encode(), "application/stix+json;version=2.1", "json"
    )


FONTS = Path(__file__).parent / "fonts"


class _Paper(FPDF):
    code = ""

    def footer(self) -> None:
        self.set_y(-12)
        self.set_font("DejaVu", "", 8)
        self.cell(0, 5, f"{self.code} Timeline", align="L")
        self.set_x(-50)
        self.cell(40, 5, f"Page {self.page_no()} of {{nb}}", align="R")


def render_pdf(ctx: ExportContext, tl: TimelineOut) -> Rendered:
    """Printable report on light paper: the shown columns, then Citations as footnotes."""
    keys = [c.key for c in tl.columns]
    pdf = _Paper(orientation="L", format="A4")
    pdf.code = ctx.incident_code
    pdf.add_font("DejaVu", "", str(FONTS / "DejaVuSans.ttf"))
    pdf.add_font("DejaVu", "B", str(FONTS / "DejaVuSans-Bold.ttf"))
    pdf.alias_nb_pages()
    pdf.set_creation_date(ctx.generated_at)
    pdf.set_compression(False)
    pdf.set_title(f"{ctx.incident_code} Timeline")
    pdf.set_auto_page_break(True, margin=15)
    pdf.add_page()
    pdf.set_font("DejaVu", "B", 16)
    pdf.cell(0, 9, f"{ctx.incident_code} Timeline", new_x=XPos.LMARGIN, new_y=YPos.NEXT)
    pdf.set_font("DejaVu", "", 8)
    pdf.multi_cell(
        0,
        4,
        f"Generated {_plain(ctx.generated_at)[:16]} UTC by {ctx.generated_by}. "
        f"Times are UTC with Clock Skew applied. {tl.matched} of {tl.total} Events, "
        f"{tl.uncited} without Evidence.",
        new_x=XPos.LMARGIN,
        new_y=YPos.NEXT,
    )
    pdf.multi_cell(0, 4, f"Filter: {ctx.filter_text}", new_x=XPos.LMARGIN, new_y=YPos.NEXT)
    pdf.ln(3)
    headers = [COLUMNS[k] for k in keys] + (
        _ORIGINAL_HEADERS[2:] if ctx.options.include_original else []
    )
    pdf.set_font("DejaVu", "", 7)
    with pdf.table(first_row_as_headings=True, line_height=4, text_align="LEFT") as table:
        table.row([h for h in headers])
        for e in tl.events:
            cells = [_cell(ctx, e, k) for k in keys]
            if ctx.options.include_original:
                cells += _original(e)[2:]
            table.row([c for c in cells])
    if ctx.options.include_citations:
        pdf.ln(4)
        pdf.set_font("DejaVu", "B", 10)
        pdf.cell(0, 6, "Citations", new_x=XPos.LMARGIN, new_y=YPos.NEXT)
        pdf.set_font("DejaVu", "", 7)
        for e in tl.events:
            for c in ctx.citations.get(e.code, []):
                line = f"{e.code}: {c['evidence']} sha256 {c['sha256']}"
                if c["locator"]:
                    line += f", {c['locator']}"
                if c["excerpt"]:
                    line += f": {c['excerpt']}"
                pdf.multi_cell(0, 3.5, line, new_x=XPos.LMARGIN, new_y=YPos.NEXT)
    return Rendered(bytes(pdf.output()), "application/pdf", "pdf")


RENDERERS = {
    ExportFormat.CSV: render_csv,
    ExportFormat.JSON: render_json,
    ExportFormat.STIX: render_stix,
    ExportFormat.PDF: render_pdf,
}
