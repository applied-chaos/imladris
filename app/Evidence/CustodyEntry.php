<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an item's Chain of Custody; append-only in PostgreSQL. `by` is null when the system acted.
 *
 * @property int $id
 * @property string $evidence_id
 * @property CarbonImmutable $occurred_at
 * @property string|null $by_id
 * @property CustodyAction $action
 * @property string $detail
 * @property bool $hash_verified
 */
final class CustodyEntry extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'action' => CustodyAction::class,
            'hash_verified' => 'boolean',
        ];
    }

    /** @return BelongsTo<Principal, $this> */
    public function by(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'by_id');
    }
}
