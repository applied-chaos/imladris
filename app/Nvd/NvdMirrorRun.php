<?php

declare(strict_types=1);

namespace App\Nvd;

use App\ReferenceData\ImportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One Mirror run and its progress; the job reference for a refresh.
 *
 * @property string $id
 * @property ImportStatus $status
 * @property string|null $requested_by
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property array<string, array{state: string, cves: int}> $progress
 * @property string|null $message
 * @property int $items_created
 * @property int $items_updated
 */
final class NvdMirrorRun extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'progress' => 'array',
        ];
    }

    public static function inFlight(): ?self
    {
        return self::query()->whereIn('status', [ImportStatus::Queued, ImportStatus::Running])->latest('created_at')->first();
    }
}
