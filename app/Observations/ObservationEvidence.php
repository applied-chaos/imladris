<?php

declare(strict_types=1);

namespace App\Observations;

use App\Evidence\EvidenceItem;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One Evidence Reference an Observation cites.
 *
 * @property string $id
 * @property string $observation_id
 * @property string $evidence_item_id
 * @property string $reference
 * @property int $position
 * @property-read EvidenceItem $item
 */
final class ObservationEvidence extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'observation_evidence';

    protected $guarded = [];

    /** @return BelongsTo<EvidenceItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'evidence_item_id');
    }
}
