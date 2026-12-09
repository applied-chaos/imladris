<?php

declare(strict_types=1);

namespace App\Observations\ClockSkew;

use App\Entities\Entity;
use App\Evidence\EvidenceItem;
use App\Http\Api\ApiException;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\StaleRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The writer of Clock-skew Corrections: it refuses a correction that overlaps another on the same source, so which one applies is never ambiguous. */
final class ClockSkewCorrections
{
    public function record(Incident $incident, EvidenceItem|Entity $source, int $offsetSeconds, CarbonImmutable $from, CarbonImmutable $until, string $rationale, Principal $author, ?string $agentRunId): ClockSkewCorrection
    {
        return DB::transaction(function () use ($incident, $source, $offsetSeconds, $from, $until, $rationale, $author, $agentRunId): ClockSkewCorrection {
            $this->lock($incident);
            $this->refuseOverlap($incident, $source, $from, $until, null);

            return ClockSkewCorrection::query()->create([
                'incident_id' => $incident->id,
                'entity_id' => $source instanceof Entity ? $source->id : null,
                'evidence_item_id' => $source instanceof EvidenceItem ? $source->id : null,
                'offset_seconds' => $offsetSeconds,
                'valid_from' => $from,
                'valid_until' => $until,
                'rationale' => $rationale,
                'author_id' => $author->id,
                'agent_run_id' => $agentRunId,
            ]);
        });
    }

    /**
     * @param  array{offset_seconds?: int, valid_from?: CarbonImmutable, valid_until?: CarbonImmutable, rationale?: string}  $changes
     *
     * @throws StaleRecord
     */
    public function revise(ClockSkewCorrection $correction, int $expectedVersion, array $changes, Principal $author): ClockSkewCorrection
    {
        return DB::transaction(function () use ($correction, $expectedVersion, $changes, $author): ClockSkewCorrection {
            $incident = Incident::query()->findOrFail($correction->incident_id);
            $this->lock($incident);
            $source = $correction->item ?? $correction->entity;
            assert($source !== null);
            $this->refuseOverlap($incident, $source, $changes['valid_from'] ?? $correction->valid_from, $changes['valid_until'] ?? $correction->valid_until, $correction->id);

            return $correction->change($expectedVersion, $changes, $author);
        });
    }

    private function lock(Incident $incident): void
    {
        Incident::query()->whereKey($incident->id)->lockForUpdate()->first();
    }

    private function refuseOverlap(Incident $incident, EvidenceItem|Entity $source, CarbonImmutable $from, CarbonImmutable $until, ?string $except): void
    {
        $clash = ClockSkewCorrection::query()
            ->where('incident_id', $incident->id)
            ->where($source instanceof Entity ? 'entity_id' : 'evidence_item_id', $source->id)
            ->where('valid_from', '<', $until)->where('valid_until', '>', $from)
            ->when($except !== null, static fn ($q) => $q->where('id', '!=', $except))
            ->exists();
        if ($clash) {
            $message = 'Another correction on this source already covers part of that window; revise it instead.';
            throw new ApiException(422, 'validation.failed', $message, ['valid_from' => [$message]]);
        }
    }
}
