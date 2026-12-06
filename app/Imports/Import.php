<?php

declare(strict_types=1);

namespace App\Imports;

use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One batch of records loaded into an Incident by one Author from one source, reversible as a unit (ADR 0005).
 *
 * @property string $incident_id
 * @property string $code
 * @property ImportRunStatus $status
 * @property string $bundle_sha256
 * @property string|null $bundle_version
 * @property string|null $source
 * @property array{name: string, version: string, options: array<string, mixed>|null, mapping_sha256: string|null}|null $parser
 * @property string|null $content_type
 * @property string|null $path
 * @property list<string> $problems
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $rolled_back_at
 * @property string|null $rollback_id
 * @property string|null $rolled_back_by
 * @property-read Principal $author
 * @property-read Principal|null $rolledBackBy
 */
final class Import extends Record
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
        return [
            ...parent::casts(),
            'status' => ImportRunStatus::class,
            'problems' => 'array',
            'parser' => 'array',
            'finished_at' => 'immutable_datetime',
            'rolled_back_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function rolledBackBy(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'rolled_back_by');
    }
}
