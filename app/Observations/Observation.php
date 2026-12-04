<?php

declare(strict_types=1);

namespace App\Observations;

use App\Models\Principal;
use App\Records\Record;
use App\Records\ReviewState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something seen in one Incident (ADR 0001); it may be wrong. Kind-specific facts are in `details`; links to a Host or
 * target Observation are foreign keys. A merged Observation stays as a tombstone with `merged_into_id` set.
 *
 * @property string $incident_id
 * @property Kind $kind
 * @property string $code
 * @property string $natural_key
 * @property string $name
 * @property array<string, mixed> $details
 * @property ReviewState $review_state
 * @property string|null $host_id
 * @property string|null $target_id
 * @property string|null $merged_into_id
 * @property-read Principal $author
 * @property-read self|null $host
 * @property-read self|null $target
 * @property-read self|null $mergedInto
 */
final class Observation extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'kind' => Kind::class,
            'details' => 'array',
            'review_state' => ReviewState::class,
        ];
    }

    /**
     * Observations that are neither merged away nor deleted.
     *
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('merged_into_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return BelongsTo<self, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(self::class, 'host_id');
    }

    /** @return BelongsTo<self, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(self::class, 'target_id');
    }

    /** @return BelongsTo<self, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    /**
     * The attributes as the API shows them: `details` plus the codes of referenced Observations.
     *
     * @return array<string, mixed>
     */
    public function facts(): array
    {
        $attributes = $this->details;
        $references = $this->kind->definition()->references();
        if (array_key_exists('host', $references)) {
            $attributes['host'] = $this->host?->code;
        }
        if (array_key_exists('target', $references)) {
            $attributes['target'] = $this->target?->code;
        }

        return $attributes;
    }
}
