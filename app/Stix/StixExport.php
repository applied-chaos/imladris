<?php

declare(strict_types=1);

namespace App\Stix;

use App\Models\Principal;
use App\Records\Record;
use App\Timeline\ExportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A STIX 2.1 export of an Incident: the job reference while it runs and, once finished, the audited record of what left
 * the system (SHA-256, size, object count, what the Export Ceiling held back). `author` is whoever asked for it.
 *
 * @property string $incident_id
 * @property ExportStatus $status
 * @property array<string, mixed> $options
 * @property string|null $sha256
 * @property int|null $size_bytes
 * @property int|null $object_count
 * @property int|null $omitted_above_ceiling
 * @property int|null $citations_withheld
 * @property string|null $path
 * @property string|null $error
 * @property CarbonImmutable|null $finished_at
 * @property-read Principal $author
 */
final class StixExport extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'status' => ExportStatus::class,
            'options' => 'array',
            'size_bytes' => 'integer',
            'object_count' => 'integer',
            'omitted_above_ceiling' => 'integer',
            'citations_withheld' => 'integer',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
