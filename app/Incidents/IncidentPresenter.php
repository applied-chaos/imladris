<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Data\IncidentData;
use App\Retention\RetentionPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class IncidentPresenter
{
    /**
     * @param  list<array{Incident, Role}>  $pairs
     * @return list<IncidentData>
     */
    public function present(array $pairs): array
    {
        $ids = array_map(static fn (array $pair): string => $pair[0]->id, $pairs);

        $members = IncidentMember::query()->whereIn('incident_id', $ids)
            ->selectRaw('incident_id, count(*) as total')->groupBy('incident_id')
            ->pluck('total', 'incident_id');
        $activity = DB::table('audit_log')->whereIn('incident_id', $ids)
            ->selectRaw('incident_id, max(occurred_at) as last')->groupBy('incident_id')
            ->pluck('last', 'incident_id');

        $periods = RetentionPeriod::query()->with('author')->whereIn('incident_id', $ids)->get()->keyBy('incident_id');

        return array_map(static function (array $pair) use ($members, $activity, $periods): IncidentData {
            [$incident, $role] = $pair;
            $last = $activity[$incident->id] ?? null;
            $count = $members[$incident->id] ?? 0;

            return IncidentData::fromIncident(
                $incident,
                $role,
                is_string($last) ? CarbonImmutable::parse($last) : null,
                is_numeric($count) ? (int) $count : 0,
                $periods->get($incident->id),
            );
        }, $pairs);
    }

    public function one(Incident $incident, Role $role): IncidentData
    {
        return $this->present([[$incident, $role]])[0];
    }
}
