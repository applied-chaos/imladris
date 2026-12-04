<?php

declare(strict_types=1);

namespace App\Observations;

use App\Models\Principal;
use App\Records\Record;
use App\Records\ReviewState;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A claim that one Observation is malicious, suspicious, benign or unknown (ADR 0006). There is no Indicator entity.
 *
 * @property string $incident_id
 * @property string $code
 * @property string $observation_id
 * @property VerdictValue $verdict
 * @property int|null $confidence
 * @property ReviewState $review_state
 * @property-read Observation $observation
 * @property-read Principal $author
 */
final class Verdict extends Record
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
        return [...parent::casts(), 'verdict' => VerdictValue::class, 'confidence' => 'integer', 'review_state' => ReviewState::class];
    }

    /** @return BelongsTo<Observation, $this> */
    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
