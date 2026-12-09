<?php

declare(strict_types=1);

namespace App\Purges;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What stays of a purged record: its id, display reference, digest, who purged it, when and why. Insert-only.
 *
 * @property string $id
 * @property string $purge_id
 * @property PurgeSubject $record_type
 * @property string $record_id
 * @property string $reference
 * @property string $incident_reference
 * @property string|null $digest
 * @property string $purged_by
 * @property CarbonImmutable $purged_at
 * @property string $reason
 */
final class Tombstone extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'purge_tombstones';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['record_type' => PurgeSubject::class, 'purged_at' => 'immutable_datetime'];
    }
}
