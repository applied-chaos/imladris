<?php

declare(strict_types=1);

namespace App\Records;

use App\Incidents\Incident;
use App\Incidents\IncidentOwnership;
use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A read-only view of one `audit_log` row. Rows are written only by AuditTrail.
 *
 * @property int $sequence
 * @property CarbonImmutable $occurred_at
 * @property string|null $author_id
 * @property string $entity_type
 * @property string $entity_id
 * @property string $action
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property-read Principal|null $author
 */
final class AuditEntry extends Model
{
    public $timestamps = false;

    protected $table = 'audit_log';

    protected $primaryKey = 'sequence';

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /**
     * Rows about the Incident itself and every row it owns (IncidentOwnership), including tombstoned ones.
     *
     * @param  Builder<AuditEntry>  $query
     */
    public function scopeForIncident(Builder $query, Incident $incident): void
    {
        $query->where(static function (Builder $any) use ($incident): void {
            foreach (IncidentOwnership::tables() as $owned) {
                $any->orWhere(static fn (Builder $one) => $one
                    ->where('entity_type', $owned->table)
                    ->whereIn('entity_id', $owned->idsFor($incident->id)));
            }
        });
    }

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'before' => 'array', 'after' => 'array'];
    }
}
