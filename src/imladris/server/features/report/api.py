import hashlib

from fastapi import APIRouter, Response

from imladris.server.audit import utcnow
from imladris.server.auth import DbSession
from imladris.server.features.incidents.access import AsLead, AsViewer
from imladris.server.features.report.bundle_export import build_bundle, render_bundle
from imladris.server.features.report.models import ReportExport, ReportFormat
from imladris.server.features.report.render import render_markdown, render_pdf
from imladris.server.features.report.schemas import ReportExportIn, ReportOut, ReportVersion
from imladris.server.features.report.service import approve_report, build_report

router = APIRouter(prefix="/incidents/{incident_code}/report", tags=["report"])

_FILES = {
    ReportFormat.MARKDOWN: ("text/markdown; charset=utf-8", "md"),
    ReportFormat.PDF: ("application/pdf", "pdf"),
    ReportFormat.JSON: ("application/json", "json"),
}


@router.get("")
def get_report(access: AsViewer, session: DbSession) -> ReportOut:
    """The Incident Report as it stands: accepted, supported Findings and the accepted Timeline,
    footnoted to Evidence. Restricted Evidence is shown by code and hash only."""
    return build_report(session, access.incident)


@router.post("/approve")
def approve(access: AsLead, session: DbSession) -> ReportVersion:
    """Approve the Report as it stands. Approving unchanged content again changes nothing; a
    change to the Findings, Timeline excerpt or footnotes starts the next draft."""
    version = approve_report(session, access.incident)
    session.commit()
    return version


@router.post("/export")
def export_report(body: ReportExportIn, access: AsViewer, session: DbSession) -> Response:
    """Download the Report as Markdown or PDF. The export is recorded in the audit history with
    the SHA-256 of the file, also sent as `X-Export-SHA256`."""
    incident = access.incident
    report = build_report(session, incident)
    match body.format:
        case ReportFormat.MARKDOWN:
            content = render_markdown(report)
        case ReportFormat.PDF:
            content = render_pdf(report, utcnow())
        case ReportFormat.JSON:
            content = render_bundle(build_bundle(session, incident))
    digest = hashlib.sha256(content).hexdigest()
    session.add(
        ReportExport(
            incident_id=incident.id,
            format=body.format,
            sha256=digest,
            size_bytes=len(content),
            version_label=report.version.label,
        )
    )
    session.commit()
    media_type, extension = _FILES[body.format]
    return Response(
        content,
        media_type=media_type,
        headers={
            "Content-Disposition": f'attachment; filename="{incident.code}-report.{extension}"',
            "X-Export-SHA256": digest,
            "X-Content-Type-Options": "nosniff",
        },
    )
