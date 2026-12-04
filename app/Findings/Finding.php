<?php

declare(strict_types=1);

namespace App\Findings;

use App\Models\Principal;
use App\Records\Record;
use App\Records\ReviewState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stated conclusion that cites Evidence, Relationships or other Findings. Evidence is cited through `Citation`
 * (claim type finding); everything else through `FindingCitation`.
 *
 * @property string $incident_id
 * @property string $code
 * @property string $statement
 * @property string $narrative
 * @property int|null $confidence
 * @property ReviewState $review_state
 * @property-read Principal $author
 */
final class Finding extends Record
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
        return [...parent::casts(), 'confidence' => 'integer', 'review_state' => ReviewState::class];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
