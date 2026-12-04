<?php

declare(strict_types=1);

namespace App\Bundles;

use App\Models\Principal;
use App\Records\Record;
use App\Timeline\ExportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A full Import Bundle export: the job reference while it runs and, once finished, the audited record of what left the
 * system (SHA-256, size, record count). `author` is the Lead who asked for it.
 *
 * @property string $incident_id
 * @property ExportStatus $status
 * @property string|null $sha256
 * @property int|null $size_bytes
 * @property int|null $record_count
 * @property int|null $withheld_evidence Restricted Evidence items left out
 * @property int|null $withheld_citations Citations to them left out
 * @property string|null $path
 * @property string|null $error
 * @property CarbonImmutable|null $finished_at
 * @property-read Principal $author
 */
final class BundleExport extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'status' => ExportStatus::class, 'size_bytes' => 'integer', 'record_count' => 'integer', 'withheld_evidence' => 'integer', 'withheld_citations' => 'integer', 'finished_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
