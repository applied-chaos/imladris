<?php

declare(strict_types=1);

namespace App\Web;

use App\Actions\CourseOfAction;
use App\Data\IncidentContextData;
use App\Data\SectionCountsData;
use App\Evidence\Evidence;
use App\Findings\Finding;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\IncidentPresenter;
use App\Indicators\Indicator;
use App\Observations\Observation;
use App\Review\Reviews;
use App\Timeline\Event;
use App\Timeline\EventKind;

/** Builds the `incident` prop the Incident layout reads: the Incident as the caller sees it, and the section counts. */
final class IncidentContext
{
    public function __construct(private readonly IncidentPresenter $presenter, private readonly Reviews $reviews) {}

    public function for(IncidentAccess $access): IncidentContextData
    {
        return new IncidentContextData($this->presenter->one($access->incident, $access->role), $this->counts($access->incident));
    }

    public function counts(Incident $incident): SectionCountsData
    {
        return new SectionCountsData(
            Observation::query()->live()->where('incident_id', $incident->id)->count(),
            Evidence::query()->where('incident_id', $incident->id)->count(),
            Finding::query()->where('incident_id', $incident->id)->count(),
            Event::query()->where('incident_id', $incident->id)->where('kind', '!=', EventKind::IncidentStatus)->count(),
            $this->reviews->proposedCount($incident),
            Indicator::query()->where('incident_id', $incident->id)->count(),
            CourseOfAction::query()->where('incident_id', $incident->id)->count(),
        );
    }
}
