<?php

declare(strict_types=1);

namespace App\Observations;

use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Merge: `absorbed` became a tombstone pointing at `survivor`. `changed` holds the survivor fields the Merge
 * rewrote and `moved` what each MergeParticipant moved, which is all that reversing needs. Reversed, never deleted.
 *
 * @property string $incident_id
 * @property string $survivor_id
 * @property string $absorbed_id
 * @property string $duplicate_of_id
 * @property array<string, array{from: mixed, to: mixed}> $changed
 * @property array<string, mixed> $moved
 * @property CarbonImmutable|null $reversed_at
 * @property string|null $reversed_by
 * @property-read Observation $survivor
 * @property-read Observation $absorbed
 * @property-read Relationship $duplicateOf
 * @property-read Principal $author
 * @property-read Principal|null $reverser
 */
final class ObservationMerge extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'changed' => 'array', 'moved' => 'array', 'reversed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Observation, $this> */
    public function survivor(): BelongsTo
    {
        return $this->belongsTo(Observation::class, 'survivor_id');
    }

    /** @return BelongsTo<Observation, $this> */
    public function absorbed(): BelongsTo
    {
        return $this->belongsTo(Observation::class, 'absorbed_id');
    }

    /** @return BelongsTo<Relationship, $this> */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(Relationship::class, 'duplicate_of_id')->withTrashed();
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'reversed_by');
    }
}
