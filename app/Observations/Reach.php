<?php

declare(strict_types=1);

namespace App\Observations;

use App\Data\ReachData;
use App\Incidents\Incident;
use App\Records\ReviewState;

/** Hosts reached by Exposures on Software, through `installed-on` or a Service naming the Software. Never stored. */
final class Reach
{
    /**
     * @param  list<ReviewState>  $allowed  Review States of the Exposure, Software, Host, Relationship and Service that count
     * @return list<ReachData>
     */
    public static function of(Incident $incident, array $allowed): array
    {
        $in = static fn (Observation $o): bool => in_array($o->review_state, $allowed, true);
        $live = Observation::query()->live()->where('incident_id', $incident->id)->get()->keyBy('id');

        $exposures = $live->filter(static fn (Observation $o): bool => $o->kind === Kind::Exposure && $in($o)
            && $o->target_id !== null && ($live->get($o->target_id)?->kind === Kind::Software) && $in($live->get($o->target_id)));
        if ($exposures->isEmpty()) {
            return [];
        }

        /** @var array<string, array<string, string>> $softwareHosts software id => host id => via code */
        $softwareHosts = [];
        $installs = Relationship::query()->where('incident_id', $incident->id)->where('type', RelationshipType::InstalledOn)->orderBy('code')->get();
        foreach ($installs as $r) {
            if (in_array($r->review_state, $allowed, true)) {
                $softwareHosts[$r->source_id][$r->target_id] ??= $r->code;
            }
        }
        $named = ObservationReference::query()->where('field', 'software')->whereIn('observation_id', $live->keys())->get();
        foreach ($named as $row) {
            $service = $live->get($row->observation_id);
            if ($service !== null && $service->kind === Kind::Service && $in($service) && $service->host_id !== null) {
                $softwareHosts[$row->referenced_id][$service->host_id] ??= $service->code;
            }
        }

        $reach = [];
        foreach ($exposures->sortBy('code') as $exposure) {
            $software = $live->get((string) $exposure->target_id);
            if ($software === null) {
                continue;
            }
            foreach ($softwareHosts[$software->id] ?? [] as $hostId => $via) {
                $host = $live->get($hostId);
                if ($host !== null && $host->kind === Kind::Host && $in($host)) {
                    $reach[] = new ReachData($exposure->code, $exposure->name, $software->code, $host->code, $host->name, $via);
                }
            }
        }
        usort($reach, static fn (ReachData $a, ReachData $b): int => [$a->exposure, $a->host, $a->via] <=> [$b->exposure, $b->host, $b->via]);

        return $reach;
    }
}
