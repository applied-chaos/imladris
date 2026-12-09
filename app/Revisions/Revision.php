<?php

declare(strict_types=1);

namespace App\Revisions;

use App\Agents\AgentRun;
use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One immutable row of a `<type>_revisions` table (ADR 0041). Subclass per type: set `$table` and `payloadClass()`.
 * The model refuses updates and deletes, as the database triggers do; write only through `Revisions`.
 *
 * @template TPayload of RevisionPayload
 *
 * @property string $id
 * @property string $record_id
 * @property int $number
 * @property array<string, mixed> $payload
 * @property CarbonImmutable $recorded_at
 * @property string $author_id
 * @property string|null $agent_run_id
 * @property string|null $reason
 * @property-read Principal $author
 * @property-read AgentRun|null $agentRun
 */
abstract class Revision extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    /** @return class-string<TPayload> */
    abstract public static function payloadClass(): string;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Revisions are immutable; append a new Revision with Revisions::append().');
        });
        static::deleting(static function (): never {
            throw new LogicException('Revisions are never deleted.');
        });
    }

    protected function casts(): array
    {
        return ['number' => 'integer', 'payload' => 'array', 'recorded_at' => 'immutable_datetime'];
    }

    /** @return TPayload */
    public function typed(): RevisionPayload
    {
        return static::payloadClass()::fromArray($this->payload);
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return BelongsTo<AgentRun, $this> */
    public function agentRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'agent_run_id');
    }

    /**
     * As of `$at`: for each record, the Revision with the highest `recorded_at <= $at` (the later number wins a tie). A record
     * first recorded after `$at` has no row. Index: `(record_id, recorded_at)`.
     *
     * @param  Builder<static>  $query
     */
    public function scopeAsOf(Builder $query, \DateTimeInterface $at): void
    {
        $table = $this->getTable();
        $latest = static::query()->from("{$table} as r")->select('r.id')
            ->whereColumn('r.record_id', "{$table}.record_id")->where('r.recorded_at', '<=', $at)
            ->orderByDesc('r.recorded_at')->orderByDesc('r.number')->limit(1);
        $query->where("{$table}.id", '=', $latest);
    }

    /**
     * The record's Revisions, newest first, with their authors.
     *
     * @return Builder<static>
     */
    public static function historyOf(Model $record): Builder
    {
        return static::query()->where('record_id', $record->getKey())->with('author')->orderByDesc('number');
    }
}
