"""Report renderers: structured Report in, Markdown or PDF bytes out."""

import re
from datetime import UTC, datetime

from fpdf import FPDF
from fpdf.enums import XPos, YPos

from imladris.server.features.events.exports import FONTS
from imladris.server.features.report.schemas import Footnote, ReportEvent, ReportOut

_SPECIAL = re.compile(r"([\\|\[\]<>*`])")


def _md(text: str) -> str:
    return _SPECIAL.sub(r"\\\1", " ".join(text.split()))


def minute(value: datetime) -> str:
    return value.astimezone(UTC).strftime("%Y-%m-%d %H:%M")


def when(event: ReportEvent) -> str:
    if event.end_time is None:
        return minute(event.time)
    end = event.end_time.astimezone(UTC)
    return f"{minute(event.time)}\u2013{end:%H:%M}"


def _aside(event: ReportEvent) -> str:
    notes = []
    if event.duration_minutes is not None:
        notes.append(f"{event.duration_minutes} min")
    if event.skew:
        notes.append(f"Clock Skew {event.skew} applied")
    return f" ({', '.join(notes)})" if notes else ""


def _marks(numbers: list[int]) -> str:
    return "".join(f"[^{n}]" for n in numbers)


def _note_line(note: Footnote) -> str:
    what = (
        "Restricted Evidence"
        if note.restricted
        else ", ".join(p for p in (note.title, note.locator) if p)
    )
    parts = [note.evidence, what]
    if note.supports:
        parts.append(f"(supports {', '.join(note.supports)})")
    if note.refutes:
        parts.append(
            f"refutes {', '.join(note.refutes)}" + (f": {note.excerpt}" if note.excerpt else "")
        )
    return " ".join(p for p in parts if p)


def render_markdown(report: ReportOut) -> bytes:
    contained = minute(report.contained_at) + " UTC" if report.contained_at else "not yet"
    approved = report.version.approved_by or "pending Lead"
    lines = [
        f"# Incident Report: {_md(report.incident_title)}",
        "",
        f"- **Incident:** {report.incident_code}",
        f"- **Incident Status:** {report.incident_status.value}",
        f"- **Report version:** {report.version.label}",
        f"- **Opened:** {minute(report.opened_at)} UTC by {_md(report.opened_by)}",
        f"- **Contained:** {contained}",
        f"- **Approved by:** {_md(approved)}",
        "",
        "## Executive summary",
        "",
        _md(report.summary),
        "",
        "## Findings",
        "",
    ]
    for i, f in enumerate(report.findings, 1):
        lines.append(
            f"{i}. **{f.code}** {_md(f.statement)}{_marks(f.footnotes)}{_marks(f.refuting)}"
        )
    if not report.findings:
        lines.append("No Finding is accepted and supported yet.")
    lines += [
        "",
        "## Timeline excerpt",
        "",
        "| Time (UTC) | Event | Description | Host | Citations |",
        "| --- | --- | --- | --- | --- |",
    ]
    for e in report.events:
        description = _md(e.description) + _aside(e)
        cites = _marks(e.footnotes) or ("no Evidence" if e.uncited else "")
        lines.append(
            f"| {when(e)} | {e.code} | {description} | {_md(', '.join(e.hosts))} | {cites} |"
        )
    lines += ["", "## Footnotes", ""]
    for n in report.footnotes:
        lines.append(f"[^{n.number}]: {_md(_note_line(n))} sha256 {n.sha256}")
    lines.append("")
    return "\n".join(lines).encode()


class _Paper(FPDF):
    label = ""
    code = ""

    def footer(self) -> None:
        self.set_y(-12)
        self.set_font("DejaVu", "", 8)
        self.cell(0, 5, f"{self.code} · Incident Report · {self.label}", align="L")
        self.set_x(-50)
        self.cell(40, 5, f"Page {self.page_no()} of {{nb}}", align="R")


def render_pdf(report: ReportOut, generated_at: datetime) -> bytes:
    pdf = _Paper(orientation="P", format="A4")
    pdf.label, pdf.code = report.version.label, report.incident_code
    pdf.add_font("DejaVu", "", str(FONTS / "DejaVuSans.ttf"))
    pdf.add_font("DejaVu", "B", str(FONTS / "DejaVuSans-Bold.ttf"))
    pdf.alias_nb_pages()
    pdf.set_creation_date(generated_at)
    pdf.set_compression(False)
    pdf.set_title(f"{report.incident_code} Incident Report")
    pdf.set_margins(18, 18, 18)
    pdf.set_auto_page_break(True, margin=18)
    pdf.add_page()

    def line(text: str, size: float = 10, bold: bool = False, height: float = 5) -> None:
        pdf.set_font("DejaVu", "B" if bold else "", size)
        pdf.multi_cell(0, height, text, new_x=XPos.LMARGIN, new_y=YPos.NEXT)

    def heading(text: str) -> None:
        pdf.ln(4)
        line(text, 12, True, 6)

    line(f"Incident Report: {report.incident_title}", 18, True, 9)
    contained = minute(report.contained_at) + " UTC" if report.contained_at else "not yet"
    line(
        f"Incident {report.incident_code} · Incident Status {report.incident_status.value} · "
        f"Report version {report.version.label}\n"
        f"Opened {minute(report.opened_at)} UTC by {report.opened_by} · Contained {contained}\n"
        f"Approved by {report.version.approved_by or 'pending Lead'}",
        9,
        height=4.5,
    )
    heading("Executive summary")
    line(report.summary)
    heading("Findings")
    for f in report.findings:
        marks = "".join(f"[{n}]" for n in (*f.footnotes, *f.refuting))
        line(f"{f.code}  {f.statement} {marks}")
        pdf.ln(1)
    if not report.findings:
        line("No Finding is accepted and supported yet.")
    heading("Timeline excerpt")
    pdf.set_font("DejaVu", "", 8)
    with pdf.table(
        first_row_as_headings=True,
        line_height=4,
        text_align="LEFT",
        col_widths=(27, 17, 74, 24, 18),
    ) as table:
        table.row(["Time (UTC)", "Event", "Description", "Host", "Citations"])
        for e in report.events:
            description = e.description + _aside(e)
            cites = ", ".join(str(n) for n in e.footnotes) or ("no Evidence" if e.uncited else "")
            table.row([when(e), e.code, description, ", ".join(e.hosts), cites])
    heading("Footnotes")
    for n in report.footnotes:
        line(f"{n.number}  {_note_line(n)}", 8, height=4)
        line(f"     sha256 {n.sha256}", 7, height=3.5)
    return bytes(pdf.output())
