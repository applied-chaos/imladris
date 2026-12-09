<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Timeline;

use App\Data\IncidentData;
use App\Data\TimelineFiltersData;
use App\Data\TimelinePage;
use App\Data\TimelinePageData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\TimelineRequest;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Timeline\Timeline;
use Inertia\Inertia;
use Inertia\Response;

final class TimelinePageController extends Controller
{
    private const int LIMIT = 500;

    #[RequiresCapability(Capability::TimelineRead)]
    public function __invoke(TimelineRequest $request, string $incident): Response
    {
        $on = $this->incident($request);
        $filter = $request->filter();
        $timeline = $request->entityUnknown()
            ? new TimelinePage([], [], false, false, null)
            : Timeline::for($this->principal($request))->page($on, $filter, null, self::LIMIT);

        return Inertia::render('Timeline/Show', ['timeline' => new TimelinePageData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            $timeline,
            new TimelineFiltersData(
                $request->filled('entity') ? $request->string('entity')->toString() : null,
                $filter->kind,
                $filter->track,
                $filter->type,
                $filter->confidence,
                $filter->reviewStatus,
                $request->filled('from') ? $request->string('from')->toString() : null,
                $request->filled('to') ? $request->string('to')->toString() : null,
                $request->filled('as_of') ? $request->string('as_of')->toString() : null,
            ),
        )]);
    }
}
