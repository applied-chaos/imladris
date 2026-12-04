<?php

declare(strict_types=1);

namespace App\Observations;

use App\Models\Principal;
use App\Records\Record;
use App\Records\ReviewState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A typed, directed link between two Observations.
 *
 * @property string $incident_id
 * @property string $code
 * @property string $type
 * @property string $source_id
 * @property string $target_id
 * @property CarbonImmutable|null $start_time
 * @property CarbonImmutable|null $stop_time
 * @property int|null $confidence
 * @property string $description
 * @property ReviewState $review_state
 * @property-read Observation $source
 * @property-read Observation $target
 * @property-read Principal $author
 */
final class Relationship extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'start_time' => 'immutable_datetime',
            'stop_time' => 'immutable_datetime',
            'confidence' => 'integer',
            'review_state' => ReviewState::class,
        ];
    }

    /** @return BelongsTo<Observation, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Observation::class, 'source_id');
    }

    /** @return BelongsTo<Observation, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Observation::class, 'target_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
