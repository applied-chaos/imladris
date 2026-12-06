<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Filters\FilterList;
use App\Models\Principal;
use App\Records\Record;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A named filter for one list, shared with the Incident's members: the Timeline keeps structured `filters` and `columns`,
 * every other list a filter-grammar `query`.
 *
 * @property string $incident_id
 * @property string $name
 * @property FilterList $list
 * @property array<string, mixed>|null $filters
 * @property string|null $query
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
        return [...parent::casts(), 'list' => FilterList::class, 'filters' => 'array', 'columns' => 'array'];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
