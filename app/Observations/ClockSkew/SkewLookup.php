<?php

declare(strict_types=1);

namespace App\Observations\ClockSkew;

use App\Observations\Observation;
use App\Records\AuditEntity;
use App\Records\AuditHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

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

        $starts = $earliest === null ? null : $this->correctionFor($observation, $earliest);
        $ends = $latest === null ? null : $this->correctionFor($observation, $latest);
        $correction = $starts ?? $ends;
        if ($correction === null) {
            return new EffectiveTime($earliest, $latest, null);
        }

        $shiftedEarliest = $earliest?->addSeconds($starts->offset_seconds ?? 0);
        $shiftedLatest = $latest?->addSeconds($ends->offset_seconds ?? 0);
        // Corrected apart, the ends can cross; the interval then spans both.
        $crossed = $shiftedEarliest !== null && $shiftedLatest !== null && $shiftedEarliest > $shiftedLatest;

        return new EffectiveTime(
            $crossed ? $shiftedLatest : $shiftedEarliest,
            $crossed ? $shiftedEarliest : $shiftedLatest,
            $correction,
            $earliest !== null && $latest !== null && ($starts === null) !== ($ends === null),
        );
    }

    /** The latest tombstoned Correction that would cover the Observation now: its removal changed the Observation's time. */
    public function removedFor(Observation $observation): ?ClockSkewCorrection
    {
        $removed = $this->removedByIncident[$observation->incident_id] ??= $this->asOf !== null
            ? $this->historic($observation->incident_id)['removed']
            : ClockSkewCorrection::onlyTrashed()->where('incident_id', $observation->incident_id)->with(ClockSkewCorrection::RELATIONS)->orderByDesc('deleted_at')->get();

        return $this->matching($removed, $observation, $observation->occurred_earliest ?? $observation->occurred_latest);
    }

    private function correctionFor(Observation $observation, CarbonImmutable $time): ?ClockSkewCorrection
    {
        $corrections = $this->byIncident[$observation->incident_id] ??= $this->asOf !== null
            ? $this->historic($observation->incident_id)['live']
            : ClockSkewCorrection::query()->where('incident_id', $observation->incident_id)->with(ClockSkewCorrection::RELATIONS)->orderBy('id')->get();

        return $this->matching($corrections, $observation, $time);
    }

    /** @return array{live: Collection<int, ClockSkewCorrection>, removed: Collection<int, ClockSkewCorrection>} the Incident's Corrections as they stood at `$asOf` */
    private function historic(string $incidentId): array
    {
        assert($this->asOf !== null);
        $history = AuditHistory::rebuild(ClockSkewCorrection::class, AuditEntity::ClockSkewCorrections, 'incident_id', $incidentId, $this->asOf);

        return ['live' => new Collection($history['live'])->load(ClockSkewCorrection::RELATIONS), 'removed' => new Collection($history['removed'])->load(ClockSkewCorrection::RELATIONS)];
    }

    /** @param Collection<int, ClockSkewCorrection> $corrections */
    private function matching(Collection $corrections, Observation $observation, ?CarbonImmutable $time): ?ClockSkewCorrection
    {
        if ($corrections->isEmpty() || $time === null) {
            return null;
        }

        foreach ($observation->citations as $citation) {
            $found = $corrections->first(fn (ClockSkewCorrection $c): bool => $c->evidence_item_id === $citation->evidence_item_id && $c->covers($time));
            if ($found !== null) {
                return $found;
            }
        }

        foreach ($observation->links as $link) {
            if ($link->role !== self::SOURCE_ROLE) {
                continue;
            }
            $found = $corrections->first(fn (ClockSkewCorrection $c): bool => $c->entity !== null && ($c->entity->merged_into ?? $c->entity->id) === ($link->entity->merged_into ?? $link->entity->id) && $c->covers($time));
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
