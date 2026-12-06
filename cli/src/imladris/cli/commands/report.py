from enum import StrEnum
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli import exports
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="report",
    help="Incident Report: accepted, Supported Findings and the Timeline, footnoted to Evidence",
    no_args_is_help=True,
)

_EXTENSIONS = {"markdown": "md", "pdf": "pdf"}


class EventsLayout(StrEnum):
    table = "table"
    grouped = "grouped"


class EventsMode(StrEnum):
    highlighted = "highlighted"
    all = "all"


Version = Annotated[int, typer.Option(help="The version you read (see `report show`)")]


def _base(code: str, report: str) -> str:
    return f"/incidents/{code}/reports/{report}"


def _summary(r: dict[str, Any]) -> str:
    approval = f", approved by {r['approved_by']}" if r["approved_by"] else ""
    banner = r["content"]["banner"]
    return f"{r['code']} {r['status']}{approval} (version {r['version']}), TLP:{banner}"


def _render(r: dict[str, Any]) -> str:
    c = r["content"]
    o = c["omitted"]
    lines = [
        _summary(r),
        f"{len(c['findings'])} Findings, {len(c['timeline'])} Events, "
        f"{len(c['footnotes'])} footnotes",
        f"Left out: {o['findings_not_supported']} Findings not Supported, "
        f"{o['findings_refuted']} refuted, {o['findings_unreviewed']} awaiting review; "
        f"{o['events_not_supported']} Events not Supported, "
        f"{o['events_unreviewed']} awaiting review",
        f"Export Ceiling TLP:{c['ceiling']}: {o['above_ceiling']} statements and "
        f"{o['citations_withheld']} cited records left out",
        _selection_line(c),
        "",
    ]
    for f in c["findings"]:
        notes = ",".join(str(n) for n in f["footnotes"])
        lines.append(f"{f['code']}  {f['text']} [{notes}]")
    for e in c["timeline"]:
        notes = ",".join(str(n) for n in e["footnotes"])
        lines.append(f"{e['code']}  {e['time']}  {e['text']} [{notes}]")
    return "\n".join(lines)


def _selection_line(c: dict[str, Any]) -> str:
    sel = c.get("selection")
    n = c["omitted"].get("excluded_by_selection", 0)
    mode = (
        f", Events: {sel['events_mode']}, {sel.get('events_layout', 'table')} layout" if sel else ""
    )
    line = f"Left out by selection: {n}{mode}"
    for w in (sel or {}).get("cited_but_excluded", []):
        line += f"\nWarning: {w['code']} is excluded but cited by {', '.join(w['cited_by'])}"
    return line


@app.command()
def generate(
    ctx: typer.Context,
    code: str,
    ceiling: Annotated[
        str | None,
        typer.Option(help="Export Ceiling, a TLP (default: the Incident's default TLP)"),
    ] = None,
    exclude: Annotated[
        list[str] | None,
        typer.Option("--exclude", help="Code of an eligible item to leave out (repeatable)"),
    ] = None,
    events: Annotated[
        EventsMode | None,
        typer.Option(help="Events to include: highlighted (default when any exist) or all"),
    ] = None,
    finding_order: Annotated[
        list[str] | None,
        typer.Option(
            "--finding-order",
            help="Eligible Finding code, in print order (repeatable); unlisted ones follow",
        ),
    ] = None,
    layout: Annotated[
        EventsLayout | None,
        typer.Option(
            help="Events as one chronological table with a Category column (default) or grouped"
            " under Category headings",
        ),
    ] = None,
) -> None:
    """Generate a draft Report from the Incident as it stands (Analyst or Lead). Records marked
    above the Export Ceiling, and Restricted Evidence, are left out and counted."""
    st = state(ctx)
    body: dict[str, Any] = {}
    if ceiling is not None:
        body["ceiling"] = ceiling
    if exclude:
        body["exclude"] = exclude
    if events is not None:
        body["events"] = events.value
    if finding_order:
        body["finding_order"] = finding_order
    if layout is not None:
        body["layout"] = layout.value
    emit(st, st.api.post(f"/incidents/{code}/reports", body), _render)


@app.command("list")
def list_(ctx: typer.Context, code: str) -> None:
    """List the Incident's Reports, newest first."""
    st = state(ctx)

    def render(items: list[dict[str, Any]]) -> str:
        rows = [
            (
                r["code"],
                r["status"],
                r["banner"],
                r["finding_count"],
                r["event_count"],
                r["generated_by"],
                utc(r["generated_at"]),
                r["approved_by"] or "-",
            )
            for r in items
        ]
        return table(
            rows, ["CODE", "STATUS", "TLP", "FINDINGS", "EVENTS", "BY", "GENERATED", "APPROVED BY"]
        )

    emit(st, st.api.get(f"/incidents/{code}/reports"), render)


@app.command()
def show(ctx: typer.Context, code: str, report: str) -> None:
    """Show what a Report includes and what it leaves out."""
    st = state(ctx)
    emit(st, st.api.get(_base(code, report)), _render)


@app.command()
def approve(ctx: typer.Context, code: str, report: str, version: Version) -> None:
    """Approve a Report as generated (Lead only). Only an approved Report can be exported."""
    st = state(ctx)
    emit(st, st.api.post(f"{_base(code, report)}/approve", {"version": version}), _summary)


@app.command()
def export(
    ctx: typer.Context,
    code: str,
    report: str,
    format_: Annotated[str, typer.Option("--format", help="markdown or pdf")],
    output: Annotated[
        Path | None, typer.Option(help="File to write (default: ./<code>-<report>.<ext>)")
    ] = None,
    timeout: Annotated[int, typer.Option(help="Seconds to wait for the export job")] = 600,
) -> None:
    """Export an approved Report: the server renders it in the background and the file is
    downloaded when it is ready, checked against the SHA-256 it recorded."""
    st = state(ctx)
    if format_ not in _EXTENSIONS:
        raise typer.BadParameter("use markdown or pdf", param_hint="--format")
    base = f"{_base(code, report)}/exports"
    job = exports.await_job(st, base, st.api.post(base, {"format": format_}), timeout)
    exports.save(st, base, job, output or Path(f"{code}-{report}.{_EXTENSIONS[format_]}"))


@app.command("exports")
def list_exports(ctx: typer.Context, code: str, report: str) -> None:
    """List past exports of a Report, newest first."""
    st = state(ctx)

    def render(items: list[dict[str, Any]]) -> str:
        rows = [
            (
                x["format"],
                x["status"],
                utc(x["requested_at"]),
                x["exported_by"],
                x["sha256"] or "-",
            )
            for x in items
        ]
        return table(rows, ["FORMAT", "STATUS", "WHEN", "BY", "SHA256"])

    emit(st, st.api.get(f"{_base(code, report)}/exports"), render)
