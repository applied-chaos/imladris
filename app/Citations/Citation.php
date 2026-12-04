<?php

declare(strict_types=1);

namespace App\Citations;

use App\Evidence\Evidence;
use App\Models\Principal;
use App\Records\Record;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pointer from a claim to an item of Evidence. The claim is polymorphic (`claim_type`, `claim_id`), so it has no foreign key.
 *
 * @property string $incident_id
 * @property ClaimType $claim_type
 * @property string $claim_id
 * @property string $evidence_id
 * @property Stance $stance
 * @property string $locator
 * @property string $excerpt
 * @property-read Evidence $evidence
 * @property-read Principal $author
 */
final class Citation extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'claim_type' => ClaimType::class, 'stance' => Stance::class];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOn(Builder $query, ClaimType $type, string $claimId): void
    {
        $query->where('claim_type', $type)->where('claim_id', $claimId);
    }

    /** @return BelongsTo<Evidence, $this> */
    public function evidence(): BelongsTo
    {
        return $this->belongsTo(Evidence::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
