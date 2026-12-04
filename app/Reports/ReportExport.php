<?php

declare(strict_types=1);

namespace App\Reports;

use App\Models\Principal;
use App\Records\Record;
use App\Timeline\ExportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An export of a Report: the job reference while it runs and, once finished, the audited record of the file that left
 * the system (format, SHA-256, size). `author` is whoever asked for it.
 *
 * @property string $incident_id
 * @property string $report_id
 * @property ReportFormat $format
 * @property ExportStatus $status
 * @property string|null $sha256
 * @property int|null $size_bytes
 * @property string|null $path
 * @property string|null $error
 * @property CarbonImmutable|null $finished_at
 * @property-read IncidentReport $report
 * @property-read Principal $author
 */
final class ReportExport extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'format' => ReportFormat::class, 'status' => ExportStatus::class, 'size_bytes' => 'integer', 'finished_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<IncidentReport, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(IncidentReport::class, 'report_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }
}
