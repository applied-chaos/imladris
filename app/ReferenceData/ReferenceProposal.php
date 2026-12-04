<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Analyst's proposed addition or change, held until a Lead or Admin reviews it. Reference Data has no Incident,
 * so the per-Incident claim review cannot hold it. `author_id` is whoever last touched the row; `proposed_by` stays put.
 *
 * @property ProposalAction $action
 * @property string|null $reference_id
 * @property array<string, mixed> $payload
 * @property ProposalState $state
 * @property string $proposed_by
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string $reason
 * @property string|null $result_id
 * @property-read Principal $proposer
 * @property-read Principal|null $reviewer
 * @property-read ReferenceItem|null $reference
 * @property-read ReferenceItem|null $result
 */
final class ReferenceProposal extends Record
{
    protected function auditIncidentId(): ?string
    {
        return null;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'action' => ProposalAction::class,
            'state' => ProposalState::class,
            'payload' => 'array',
            'reviewed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Principal, $this> */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'proposed_by');
    }

    /** @return BelongsTo<Principal, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'reviewed_by');
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'reference_id');
    }

    /** @return BelongsTo<ReferenceItem, $this> */
    public function result(): BelongsTo
    {
        return $this->belongsTo(ReferenceItem::class, 'result_id');
    }
}
