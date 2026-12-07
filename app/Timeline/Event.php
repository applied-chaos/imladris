<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Models\Principal;
use App\Records\Record;
use App\Records\ReviewState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something that happened at a time or over a span during an Incident. `starts_at` and `ends_at` are as the source
 * clock recorded them; Clock Skew is applied on read, never stored. Evidence is cited through `Citation` (claim type event).
 *
 * @property string $incident_id
 * @property string $code
 * @property EventKind $kind
 * @property string $title
 * @property string $description
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property Precision $precision
 * @property string $original_timestamp
 * @property string $source_zone
 * @property ReviewState $review_state
 * @property int $link_revision
 * @property string|null $category_id
 * @property ActorSide|null $actor_side
 * @property EventBasis|null $basis
 * @property int|null $confidence
 * @property-read Principal $author
 */
final class Event extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function auditCode(): string
    {
        return $this->code;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'kind' => EventKind::class,
            'precision' => Precision::class,
            'actor_side' => ActorSide::class,
            'basis' => EventBasis::class,
            'review_state' => ReviewState::class,
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /** Recorded by an Incident Status change, not claimed by an analyst: no Evidence needed, not reviewable, not editable. */
    public function isStatusChange(): bool
    {
        return $this->kind === EventKind::IncidentStatus;
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return HasMany<EventLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(EventLink::class);
    }
}
