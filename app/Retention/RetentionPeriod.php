<?php

declare(strict_types=1);

namespace App\Retention;

use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How long a closed Incident is kept. `author_id` is the Lead who closed it; reopening tombstones the row.
 *
 * @property string $incident_id
 * @property RetentionYears $years
 * @property CarbonImmutable $closed_at
 * @property CarbonImmutable $expires_at
 * @property-read Principal $author
 */
final class RetentionPeriod extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'years' => RetentionYears::class,
            'closed_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
