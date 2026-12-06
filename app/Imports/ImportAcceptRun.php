<?php

declare(strict_types=1);

namespace App\Imports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One accept of an Import's proposed claims and its progress; the job reference for a queued accept.
 *
 * @property string $id
 * @property string $incident_id
 * @property string $import_id
 * @property string $requested_by
 * @property ImportRunStatus $status
 * @property int $total
 * @property int $done
 * @property list<string> $accepted
 * @property list<array{code: string, reason: string}> $skipped
 * @property list<string> $problems
 * @property CarbonImmutable|null $finished_at
 */
final class ImportAcceptRun extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['total' => 0, 'done' => 0, 'accepted' => '[]', 'skipped' => '[]', 'problems' => '[]'];

    protected function casts(): array
    {
        return [
            'status' => ImportRunStatus::class,
            'accepted' => 'array',
            'skipped' => 'array',
            'problems' => 'array',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
