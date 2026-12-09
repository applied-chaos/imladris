<?php

declare(strict_types=1);

namespace App\Observations\ClockSkew;

use App\Observations\Observation;
use App\Records\AuditEntity;
use App\Support\Scalar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Applies Clock-skew Corrections to Observations for display. Make one per request (it caches per Incident) and never
 * keep it in a singleton. With `$asOf` it sees the Corrections as they stood then (rebuilt from the audit log), so a later
 * revision or removal does not change an earlier view.
 */
final class SkewLookup
{
    public const string SOURCE_ROLE = 'source';

    /** @var array<string, Collection<int, ClockSkewCorrection>> */
    private array $byIncident = [];

    /** @var array<string, Collection<int, ClockSkewCorrection>> */
    private array $removedByIncident = [];

    public function __construct(private readonly ?CarbonImmutable $asOf = null) {}

    public function for(Observation $observation): EffectiveTime
    {
        $earliest = $observation->occurred_earliest;
        $latest = $observation->occurred_latest;
        if ($earliest === null && $latest === null) {
            return new EffectiveTime(null, null, null);
        }

        $correction = $this->correctionFor($observation);
        if ($correction === null) {
            return new EffectiveTime($earliest, $latest, null);
        }

        return new EffectiveTime($earliest?->addSeconds($correction->offset_seconds), $latest?->addSeconds($correction->offset_seconds), $correction);
    }

    /** The latest tombstoned Correction that would cover the Observation now: its removal changed the Observation's time. */
    public function removedFor(Observation $observation): ?ClockSkewCorrection
    {
        $removed = $this->removedByIncident[$observation->incident_id] ??= $this->asOf !== null
            ? $this->historic($observation->incident_id)['removed']
            : ClockSkewCorrection::onlyTrashed()->where('incident_id', $observation->incident_id)->with(ClockSkewCorrection::RELATIONS)->orderByDesc('deleted_at')->get();

        return $this->matching($removed, $observation);
    }

    private function correctionFor(Observation $observation): ?ClockSkewCorrection
    {
        $corrections = $this->byIncident[$observation->incident_id] ??= $this->asOf !== null
            ? $this->historic($observation->incident_id)['live']
            : ClockSkewCorrection::query()->where('incident_id', $observation->incident_id)->with(ClockSkewCorrection::RELATIONS)->orderBy('id')->get();

        return $this->matching($corrections, $observation);
    }

    /**
     * Each Correction of the Incident as its last audit row at or before `$asOf` left it: `live` ones in id order, `removed` ones
     * (tombstoned by then) newest removal first.
     *
     * @return array{live: Collection<int, ClockSkewCorrection>, removed: Collection<int, ClockSkewCorrection>}
     */
    private function historic(string $incidentId): array
    {
        $rows = DB::table('audit_log')->where('entity_type', AuditEntity::ClockSkewCorrections->value)->where('occurred_at', '<=', $this->asOf)
            ->whereRaw("coalesce(after->>'incident_id', before->>'incident_id') = ?", [$incidentId])->orderBy('sequence')->get();
        $last = [];
        foreach ($rows as $row) {
            $last[Scalar::string($row->entity_id)] = $row->after;
        }
        $live = [];
        $removed = [];
        foreach ($last as $id => $after) {
            $attributes = is_string($after) ? json_decode($after, true, flags: JSON_THROW_ON_ERROR) : null;
            if (! is_array($attributes)) {
                continue;
            }
            $correction = new ClockSkewCorrection;
            $correction->setRawAttributes($attributes, true);
            $correction->exists = true;
            ($attributes['deleted_at'] ?? null) === null ? $live[$id] = $correction : $removed[] = $correction;
        }
        ksort($live);
        usort($removed, static fn (ClockSkewCorrection $a, ClockSkewCorrection $b): int => $b->deleted_at <=> $a->deleted_at);

        return ['live' => new Collection(array_values($live))->load(ClockSkewCorrection::RELATIONS), 'removed' => new Collection($removed)->load(ClockSkewCorrection::RELATIONS)];
    }

    /** @param Collection<int, ClockSkewCorrection> $corrections */
    private function matching(Collection $corrections, Observation $observation): ?ClockSkewCorrection
    {
        if ($corrections->isEmpty()) {
            return null;
        }

        foreach ($observation->citations as $citation) {
            $found = $corrections->first(fn (ClockSkewCorrection $c): bool => $c->evidence_item_id === $citation->evidence_item_id && $this->coversObservation($c, $observation));
            if ($found !== null) {
                return $found;
            }
        }

        foreach ($observation->links as $link) {
            if ($link->role !== self::SOURCE_ROLE) {
                continue;
            }
            $found = $corrections->first(fn (ClockSkewCorrection $c): bool => $c->entity !== null && ($c->entity->merged_into ?? $c->entity->id) === ($link->entity->merged_into ?? $link->entity->id) && $this->coversObservation($c, $observation));
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private function coversObservation(ClockSkewCorrection $c, Observation $o): bool
    {
        return ($o->occurred_earliest === null || $c->covers($o->occurred_earliest)) && ($o->occurred_latest === null || $c->covers($o->occurred_latest));
    }
}
