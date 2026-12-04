<?php

declare(strict_types=1);

namespace App\Review;

use App\Models\Principal;
use App\Records\Record;
use App\Records\ReviewState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One decision on a claim: who accepted or rejected it and why. `author_id` is the reviewer.
 *
 * @property string $incident_id
 * @property ReviewKind $claim_type
 * @property string $claim_id
 * @property ReviewState $state
 * @property string $reason
 * @property-read Principal $author
 */
final class ClaimReview extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'claim_type' => ReviewKind::class, 'state' => ReviewState::class];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
