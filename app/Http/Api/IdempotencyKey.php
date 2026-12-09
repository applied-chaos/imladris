<?php

declare(strict_types=1);

namespace App\Http\Api;

use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored write per (Principal, key). `status` is null until the first request finishes.
 *
 * @property string $id
 * @property string $principal_id
 * @property string $key
 * @property string $request_hash
 * @property int|null $status
 * @property string|null $response_body
 * @property string|null $response_content_type
 * @property CarbonImmutable $created_at
 */
final class IdempotencyKey extends Model
{
    use HasUuids, Prunable;

    protected $table = 'idempotency_keys';

    protected $guarded = [];

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(7));
    }

    /** @return BelongsTo<Principal, $this> */
    public function principal(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }
}
