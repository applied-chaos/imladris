<?php

declare(strict_types=1);

namespace App\Records;

use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the append-only audit log. Read through this model; rows are written only by `Record`.
 *
 * @property int $sequence
 * @property CarbonImmutable $occurred_at
 * @property string $author_id
 * @property string|null $incident_id
 * @property string $entity_type
 * @property string $entity_id
 * @property string $action
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property-read Principal $author
 */
final class AuditEntry extends Model
{
    protected $table = 'audit_log';

    protected $primaryKey = 'sequence';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'before' => 'array', 'after' => 'array'];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class);
    }
}
