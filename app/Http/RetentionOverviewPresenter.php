<?php

declare(strict_types=1);

namespace App\Http;

use App\Data\ClosedIncidentData;
use App\Data\RetentionOverviewData;
use App\Data\TombstoneData;
use App\Incidents\Incident;
use App\Incidents\IncidentStatus;
use App\Retention\IncidentTombstone;
use App\Retention\PurgeState;
use App\Retention\RetentionPeriod;
use App\Retention\RetentionPeriods;
use App\Retention\RetentionYears;

final class RetentionOverviewPresenter
{
    public function __construct(private readonly RetentionPeriods $periods) {}

    public function overview(): RetentionOverviewData
    {
        $now = now();
        $closed = [];
        $live = RetentionPeriod::query()->with('author')->get();
        $incidents = Incident::query()->whereIn('id', $live->pluck('incident_id'))->where('status', IncidentStatus::Closed)->get()->keyBy('id');
        foreach ($live as $period) {
            $incident = $incidents->get($period->incident_id);
            if ($incident !== null) {
                $closed[] = new ClosedIncidentData($incident->code, $incident->title, $period->closed_at->toIso8601ZuluString(), $period->author->username, $period->years, $period->expires_at->toIso8601ZuluString(), $period->expires_at <= $now ? PurgeState::Eligible : PurgeState::NotYet, $period->version);
            }
        }
        $tombstones = IncidentTombstone::query()->with(['purger', 'retentionSetter'])->orderByDesc('purged_at')->get();
        foreach ($tombstones as $t) {
            $closed[] = new ClosedIncidentData($t->code, $t->title, $t->closed_at->toIso8601ZuluString(), $t->retentionSetter->username, $t->retention_years, $t->expires_at->toIso8601ZuluString(), PurgeState::Purged, null);
        }
        usort($closed, static fn (ClosedIncidentData $a, ClosedIncidentData $b): int => strcmp($b->code, $a->code));

        return new RetentionOverviewData(
            $this->periods->defaultYears()->value,
            RetentionYears::offered(),
            $closed,
            array_values($tombstones->map(TombstoneData::of(...))->all()),
        );
    }

    public function row(string $code): ClosedIncidentData
    {
        $row = collect($this->overview()->closed)->firstWhere('code', $code);
        assert($row instanceof ClosedIncidentData);

        return $row;
    }
}
