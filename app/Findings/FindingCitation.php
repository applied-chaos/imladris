<?php

declare(strict_types=1);

namespace App\Findings;

use App\Citations\Stance;
use App\Models\Principal;
use App\Records\Record;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Finding's Citation of a record that is not Evidence, so `target_id` has no foreign key.
 *
 * @property string $incident_id
 * @property string $finding_id
 * @property CitationTarget $target_type
 * @property string $target_id
 * @property Stance $stance
 * @property string $locator
 * @property string $excerpt
 * @property-read Finding $finding
 * @property-read Principal $author
 */
final class FindingCitation extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'target_type' => CitationTarget::class, 'stance' => Stance::class];
    }

    /** @return BelongsTo<Finding, $this> */
    public function finding(): BelongsTo
    {
        return $this->belongsTo(Finding::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
