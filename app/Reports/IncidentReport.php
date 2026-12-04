<?php

declare(strict_types=1);

namespace App\Reports;

use App\Data\ReportContentData;
use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A snapshot of what the Incident's accepted, Supported Findings and Timeline said when it was generated. `content` never
 * changes afterwards; approval by a Lead is the only update. `author` is whoever generated it.
 *
 * @property string $incident_id
 * @property string $code
 * @property ReportStatus $status
 * @property array<string, mixed> $content
 * @property string|null $approved_by_id
 * @property CarbonImmutable|null $approved_at
 * @property-read Principal $author
 * @property-read Principal|null $approver
 */
final class IncidentReport extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function auditCode(): string
    {
        return $this->code;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'status' => ReportStatus::class, 'content' => 'array', 'approved_at' => 'immutable_datetime'];
    }

    public function document(): ReportContentData
    {
        return ReportContentData::from($this->content);
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'approved_by_id');
    }
}
