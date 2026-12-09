<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\PublishedReportData;
use App\Data\PublishedReportPage;
use App\Data\PublishedReportSummaryData;
use App\Data\ReportView;
use App\Http\Access\RequiresCapability;
use App\Http\Api\CursorPage;
use App\Http\Requests\ReportRequest;
use App\Incidents\Capability;
use App\Reports\PublishedReport;
use App\Reports\PublishedReports;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reports on an Incident (PRD FR-15). A report is a projection of Assertions, Reviews and Assessments as of a time, never stored
 * until published; a Published Report is what stakeholders were told and can never change.
 */
final class ReportController extends Controller
{
    public function __construct(private readonly PublishedReports $reports) {}

    /**
     * The report as of `as_of` (default now, never future) as JSON (`report`) and Markdown (`markdown`) with the digests a Published Report would carry.
     * Only references appear: Observation content and Evidence names are excluded, and Restricted Items are counted, not listed.
     */
    #[Response(200, 'The report', type: 'ReportView')]
    #[Response(403, 'Needs report.read on the Incident')]
    #[Response(422, 'as_of is not a time, or is in the future')]
    #[RequiresCapability(Capability::ReportRead)]
    public function show(ReportRequest $request, string $incident): ReportView
    {
        return $this->reports->render($this->principal($request), $this->incident($request), $request->asOf());
    }

    /** Publish the report as of `as_of` (body `{as_of?}`, default now), immutable with digests and you as author. The same report again returns the existing one (200); changed content stores a new one (201). */
    #[Response(201, 'The new Published Report', type: 'PublishedReportData')]
    #[Response(200, 'An identical Published Report already existed', type: 'PublishedReportData')]
    #[Response(403, 'Needs report.publish on the Incident (a Reviewer)')]
    #[Response(422, 'as_of is not a time, or is in the future')]
    #[RequiresCapability(Capability::ReportPublish)]
    public function publish(ReportRequest $request, string $incident): JsonResponse
    {
        [$report, $created] = $this->reports->publish($this->principal($request), $this->incident($request), $request->asOf());

        return response()->json(PublishedReportData::fromReport($report->load(['author', 'incident'])), $created ? 201 : 200);
    }

    /** The Incident's Published Reports, newest first. */
    #[Response(200, 'A page of Published Reports', type: 'PublishedReportPage')]
    #[Response(403, 'Needs report.read on the Incident')]
    #[RequiresCapability(Capability::ReportRead)]
    public function index(Request $request, string $incident): PublishedReportPage
    {
        $page = CursorPage::of(
            PublishedReport::newestFirst($this->incident($request)),
            $request,
            static fn (PublishedReport $r): PublishedReport => $r,
        );

        return new PublishedReportPage(array_map(PublishedReportSummaryData::fromReport(...), $page['data']), $page['next_cursor']);
    }

    /** One Published Report as it was stored, by `RPT-n` or id. */
    #[Response(200, 'The Published Report', type: 'PublishedReportData')]
    #[Response(403, 'Needs report.read on the Incident')]
    #[Response(404, 'No such Published Report in this Incident')]
    #[RequiresCapability(Capability::ReportRead)]
    public function get(Request $request, string $incident, string $report): PublishedReportData
    {
        $found = PublishedReport::inIncident($this->incident($request), $report);

        return PublishedReportData::fromReport($found);
    }
}
