<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Reports;

use App\Data\IncidentData;
use App\Data\PublishedReportData;
use App\Data\PublishedReportPageData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Reports\PublishedReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ReportPageController extends Controller
{
    #[RequiresCapability(Capability::ReportRead)]
    public function __invoke(Request $request, string $incident, string $report): Response
    {
        $on = $this->incident($request);
        $found = PublishedReport::query()->with(['author', 'incident'])->where('incident_id', $on->id)->whereIdOrReference($report)->first() ?? throw new NotFoundHttpException;

        return Inertia::render('Reports/Show', ['page' => new PublishedReportPageData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            PublishedReportData::fromReport($found),
        )]);
    }
}
