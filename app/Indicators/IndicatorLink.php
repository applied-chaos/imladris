<?php

declare(strict_types=1);

namespace App\Indicators;

use App\Observations\Observation;
use App\Records\Record;
use App\ReferenceData\ReferenceItem;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Indicator's `based-on` or `indicates` link to an Observation of the Incident or a Reference Data item, exactly one of the two.
 * Part of the Indicator and reviewed with it, not a claim of its own.
 *
 * @property string $incident_id
 * @property string $indicator_id
 * @property IndicatorRelation $relation
 * @property string|null $observation_id
 * @property string|null $reference_id
 * @property-read Indicator $indicator
 * @property-read Observation|null $observation
 * @property-read ReferenceItem|null $reference
 */
final class IndicatorLink extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'relation' => IndicatorRelation::class];
    }

    /** @return BelongsTo<Indicator, $this> */
    public function indicator(): BelongsTo
    {
        return $this->belongsTo(Indicator::class);
    }

    /** @return BelongsTo<Observation, $this> */
    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class);
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'reference_id');
    }
}
