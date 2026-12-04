<?php

declare(strict_types=1);

namespace App\Retention;

use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a Purge leaves behind. PostgreSQL refuses every change except stamping `blobs_removed_at`, and every delete.
 *
 * @property string $id
 * @property string $incident_id
 * @property string $code
 * @property string $title
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable $closed_at
 * @property RetentionYears $retention_years
 * @property string $retention_set_by
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $purged_at
 * @property string $purged_by
 * @property list<array{code: string, sha256: string, size_bytes: int, status: string}> $manifest
 * @property string $manifest_sha256
 * @property list<string> $storage_keys
 * @property CarbonImmutable|null $blobs_removed_at
 * @property-read Principal $purger
 * @property-read Principal $retentionSetter
 */
final class IncidentTombstone extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'retention_years' => RetentionYears::class,
            'expires_at' => 'immutable_datetime',
            'purged_at' => 'immutable_datetime',
            'manifest' => 'array',
            'storage_keys' => 'array',
            'blobs_removed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Principal, $this> */
    public function purger(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'purged_by');
    }

    /** @return BelongsTo<Principal, $this> */
    public function retentionSetter(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'retention_set_by');
    }
}
