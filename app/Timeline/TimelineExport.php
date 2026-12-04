<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An export of the Timeline: the job reference while it runs and, once finished, the audited record of what left the
 * system (format, SHA-256, size, event count). `author` is whoever asked for it.
 *
 * @property string $incident_id
 * @property ExportFormat $format
 * @property ExportStatus $status
 * @property array<string, mixed> $filters
 * @property list<string> $columns
 * @property array<string, mixed> $options
 * @property string|null $sha256
 * @property int|null $size_bytes
 * @property int|null $event_count
 * @property int|null $omitted_above_ceiling
 * @property string|null $path
 * @property string|null $error
 * @property CarbonImmutable|null $finished_at
 * @property-read Principal $author
 */
final class TimelineExport extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'format' => ExportFormat::class,
            'status' => ExportStatus::class,
            'filters' => 'array',
            'columns' => 'array',
            'options' => 'array',
            'size_bytes' => 'integer',
            'event_count' => 'integer',
            'omitted_above_ceiling' => 'integer',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
