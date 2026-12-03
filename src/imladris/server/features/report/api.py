import hashlib
from collections.abc import Callable
from dataclasses import dataclass

from fastapi import APIRouter, HTTPException, Response, status
from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.auth import DbSession
from imladris.server.features.incidents.access import AsViewer, LeadEvenIfClosed
from imladris.server.features.incidents.models import Incident, Role
from imladris.server.features.report.bundle_export import build_bundle, render_bundle
from imladris.server.features.report.models import ReportExport, ReportFormat
from imladris.server.features.report.render import render_markdown, render_pdf
from imladris.server.features.report.schemas import ReportExportIn, ReportOut, ReportVersion
from imladris.server.features.report.service import approve_report, build_report

router = APIRouter(prefix="/incidents/{incident_code}/report", tags=["report"])


def _json(session: Session, incident: Incident) -> bytes:
    return render_bundle(build_bundle(session, incident))


@dataclass(frozen=True)
class _Format:
    media_type: str
    extension: str
    render: Callable[[Session, Incident, ReportOut], bytes]


_FORMATS = {
    ReportFormat.MARKDOWN: _Format(
        "text/markdown; charset=utf-8", "md", lambda _s, _i, report: render_markdown(report)
    ),
    ReportFormat.PDF: _Format(
        "application/pdf", "pdf", lambda _s, _i, report: render_pdf(report, utcnow())
    ),
    ReportFormat.JSON: _Format(
        "application/json",
        "json",
        lambda session, incident, _r: render_bundle(build_bundle(session, incident)),
    ),
}


@router.get("")
def get_report(access: AsViewer, session: DbSession) -> ReportOut:
    """The Incident Report as it stands: accepted, supported Findings and the accepted Timeline,
    footnoted to Evidence. Restricted Evidence is shown by code and hash only."""
    return build_report(session, access.incident)


@router.post("/approve")
def approve(access: LeadEvenIfClosed, session: DbSession) -> ReportVersion:
    """Approve the Report as it stands, also once the Incident is closed. Approving unchanged
    content again changes nothing; a change to the Findings, Timeline excerpt or footnotes starts
    the next draft."""
    version = approve_report(session, access.incident)
    session.commit()
    return version


@router.post("/export")
def export_report(body: ReportExportIn, access: AsViewer, session: DbSession) -> Response:
    """Download the Report as Markdown or PDF, or the whole Incident as an Import Bundle (JSON,
    Lead only). The export is recorded in the audit history with the SHA-256 of the file, also
    sent as `X-Export-SHA256`."""
    incident = access.incident
    if body.format is ReportFormat.JSON and access.role.rank < Role.LEAD.rank:
        raise HTTPException(status.HTTP_403_FORBIDDEN, "Only a Lead can export the whole Incident")
    report = build_report(session, incident)
    chosen = _FORMATS[body.format]
    content = chosen.render(session, incident, report)
    digest = hashlib.sha256(content).hexdigest()
    filename = f"{incident.code}-report.{chosen.extension}"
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
    return Response(
        content,
        media_type=chosen.media_type,
        headers={
            "Content-Disposition": f'attachment; filename="{filename}"',
            "X-Export-SHA256": digest,
            "X-Content-Type-Options": "nosniff",
        },
    )
