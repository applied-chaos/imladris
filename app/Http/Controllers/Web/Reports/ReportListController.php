<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Reports;

use App\Data\IncidentData;
use App\Data\PublishedReportSummaryData;
use App\Data\ReportPageData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Reports\PublishedReport;
use App\Reports\PublishedReports;
use Inertia\Inertia;
use Inertia\Response;

final class ReportListController extends Controller
{
    private const int LIMIT = 200;

    #[RequiresCapability(Capability::ReportRead)]
    public function __invoke(ReportRequest $request, string $incident, PublishedReports $reports): Response
    {
        $on = $this->incident($request);
        $published = PublishedReport::query()->with('author')->where('incident_id', $on->id)->orderByDesc('published_at')->orderByDesc('id')->limit(self::LIMIT)->get();

        return Inertia::render('Reports/Index', ['page' => new ReportPageData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            $reports->render($this->principal($request), $on, $request->asOf()),
            $request->filled('as_of') ? $request->string('as_of')->toString() : null,
            array_values($published->map(PublishedReportSummaryData::fromReport(...))->all()),
        )]);
    }
}
