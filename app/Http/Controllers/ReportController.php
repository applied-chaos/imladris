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
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reports on an Incident (PRD FR-15). A report is a projection of Assertions, Reviews and Assessments as of a time, never stored
 * until published; a Published Report is what stakeholders were told and can never change.
 */
final class ReportController extends Controller
{
    public function __construct(private readonly PublishedReports $reports) {}

    /**
     * The report as of `as_of` (an instant, default now, never in the future), in JSON (`report`) and Markdown (`markdown`) with the
     * digests a Published Report of it would carry. `report.conclusions` are the accepted Assertions with confidence, review,
     * Independent Support and the Observation and Evidence references behind them; `report.limitations` list unreviewed, disputed
     * and stale Assertions (and accepted ones resting on a single source). Only references appear: Observation content and Evidence
     * names are never included, and Restricted Evidence Items are counted, not listed.
     */
    #[Response(200, 'The report', type: 'ReportView')]
    #[Response(403, 'Needs report.read on the Incident')]
    #[Response(422, 'as_of is not a time, or is in the future')]
    #[RequiresCapability(Capability::ReportRead)]
    public function show(ReportRequest $request, string $incident): ReportView
    {
        return $this->reports->render($this->principal($request), $this->incident($request), $request->asOf());
    }

    /**
     * Publish the report as of `as_of` (`publish_report`; body `{as_of?}`, default now): stores its JSON and Markdown with their
     * digests, the as-of time and you as author. Immutable from then on. Publishing the same report again returns the existing one
     * (200) and writes nothing; if the Incident changed, the content differs and a new one is stored (201).
     */
    #[Response(201, 'The new Published Report', type: 'PublishedReportData')]
    #[Response(200, 'An identical Published Report already existed', type: 'PublishedReportData')]
    #[Response(403, 'Needs report.publish on the Incident (a Reviewer)')]
    #[Response(422, 'as_of is not a time, or is in the future')]
    #[RequiresCapability(Capability::ReportPublish)]
    public function publish(ReportRequest $request, string $incident): JsonResponse
    {
        [$report, $created] = $this->reports->publish($this->principal($request), $this->incident($request), $request->asOf());

        return response()->json($this->data($report->load(['author', 'incident'])), $created ? 201 : 200);
    }

    /** The Incident's Published Reports, newest first. */
    #[Response(200, 'A page of Published Reports', type: 'PublishedReportPage')]
    #[Response(403, 'Needs report.read on the Incident')]
    #[RequiresCapability(Capability::ReportRead)]
    public function index(Request $request, string $incident): PublishedReportPage
    {
        $page = CursorPage::of(
            PublishedReport::query()->with('author')->where('incident_id', $this->incident($request)->id)->orderByDesc('published_at')->orderByDesc('id'),
            $request,
            static fn (PublishedReport $r): PublishedReport => $r,
        );

        return new PublishedReportPage(array_map(static function (PublishedReport $r): PublishedReportSummaryData {
            $content = PublishedReports::decode($r);

            return new PublishedReportSummaryData($r->id, $r->reference, $r->as_of->toIso8601ZuluString('microsecond'), $r->author->username, $r->published_at->toIso8601String(), $r->digest, count($content->conclusions), count($content->limitations));
        }, $page['data']), $page['next_cursor']);
    }

    /** One Published Report as it was stored, by `RPT-n` or id. */
    #[Response(200, 'The Published Report', type: 'PublishedReportData')]
    #[Response(403, 'Needs report.read on the Incident')]
    #[Response(404, 'No such Published Report in this Incident')]
    #[RequiresCapability(Capability::ReportRead)]
    public function get(Request $request, string $incident, string $report): PublishedReportData
    {
        $found = PublishedReport::query()->with(['author', 'incident'])->where('incident_id', $this->incident($request)->id)->whereIdOrReference($report)->first() ?? throw new NotFoundHttpException;

        return $this->data($found);
    }

    private function data(PublishedReport $r): PublishedReportData
    {
        return new PublishedReportData($r->id, $r->reference, $r->incident->reference, $r->as_of->toIso8601ZuluString('microsecond'), $r->author->username, $r->published_at->toIso8601String(), $r->digest, $r->markdown_digest, PublishedReports::decode($r), $r->markdown);
    }
}
