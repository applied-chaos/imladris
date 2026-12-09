<?php

declare(strict_types=1);

namespace App\Agents;

use App\Incidents\Incident;
use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;

/**
 * One session of an Agent working: what model and tools it used and why. Every Agent write names an open Run.
 * A Run closes explicitly, or after `IDLE_HOURS` without a request that named it.
 *
 * @property string $id
 * @property string $agent_id
 * @property string|null $incident_id
 * @property string $model
 * @property list<string> $tools
 * @property string $purpose
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable|null $closed_at
 * @property RunClosure|null $close_reason
 * @property-read Principal $agent
 * @property-read Incident|null $incident
 */
final class AgentRun extends Model
{
    use HasUuids;

    public const int IDLE_HOURS = 24;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tools' => 'array',
            'opened_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'close_reason' => RunClosure::class,
        ];
    }

    /** @return BelongsTo<Principal, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'agent_id');
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @param Builder<AgentRun> $query */
    public function scopeIdle(Builder $query): void
    {
        $query->whereNull('closed_at')->where('last_activity_at', '<', Date::now()->subHours(self::IDLE_HOURS));
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /** Closes an open Run and does nothing to a closed one, so a retry or a race cannot rewrite how it ended. */
    public function close(RunClosure $reason): void
    {
        self::query()->whereKey($this->id)->whereNull('closed_at')->update(['closed_at' => Date::now(), 'close_reason' => $reason->value, 'updated_at' => Date::now()]);
        $this->refresh();
    }

    public function touchActivity(): void
    {
        self::query()->whereKey($this->id)->whereNull('closed_at')->update(['last_activity_at' => Date::now()]);
    }
}
