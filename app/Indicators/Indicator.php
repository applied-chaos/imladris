<?php

declare(strict_types=1);

namespace App\Indicators;

use App\Models\Principal;
use App\Records\Record;
use App\Records\ReviewState;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Date;

/**
 * Detection content built on what an Incident found (ADR 0033): a claim with Citations, a Review State and markings.
 * `pattern_type` and `pattern` never change; for STIX the stored pattern is the canonical form.
 *
 * @property string $incident_id
 * @property string $code
 * @property string $name
 * @property string $description
 * @property PatternType $pattern_type
 * @property string $pattern
 * @property string|null $pattern_version
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_until
 * @property list<string> $indicator_types
 * @property list<string> $kill_chain_phases
 * @property ReviewState $review_state
 * @property int|null $confidence
 * @property int $link_revision
 * @property-read Principal $author
 */
final class Indicator extends Record
{
    protected $table = 'indicators';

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
            'pattern_type' => PatternType::class,
            'review_state' => ReviewState::class,
            'valid_from' => 'immutable_datetime',
            'valid_until' => 'immutable_datetime',
            'indicator_types' => 'array',
            'kill_chain_phases' => 'array',
        ];
    }

    public function expired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->lte(Date::now());
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return HasMany<IndicatorLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(IndicatorLink::class);
    }
}
