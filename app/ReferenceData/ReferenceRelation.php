<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Records\Record;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property RelationType $type
 * @property string $source_id
 * @property string $target_id
 * @property string|null $stix_id
 * @property-read ReferenceItem $source
 * @property-read ReferenceItem $target
 */
final class ReferenceRelation extends Record
{
    protected function auditIncidentId(): ?string
    {
        return null;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'type' => RelationType::class];
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'source_id');
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'target_id');
    }
}
