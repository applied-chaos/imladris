<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Models\Principal;
use App\Records\Record;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A named Timeline filter with its column set, shared with the Incident's members.
 *
 * @property string $incident_id
 * @property string $name
 * @property array<string, mixed> $filters
 * @property list<string> $columns
 * @property-read Principal $author
 */
final class SavedFilter extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'filters' => 'array', 'columns' => 'array'];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
