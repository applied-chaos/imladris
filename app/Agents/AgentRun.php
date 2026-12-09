<?php

declare(strict_types=1);

namespace App\Agents;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use App\References\HasDisplayReference;
use App\References\ReferenceType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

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
    use HasDisplayReference;
    use HasUuids;

    public const int IDLE_HOURS = 24;

    protected $guarded = [];

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::AgentRun;
    }

    protected static function booted(): void
    {
        self::created(static fn (self $run) => AuditTrail::append(AuditEntity::AgentRuns, $run->id, AuditAction::Created, $run->agent_id, null, $run->getAttributes()));
    }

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
        $now = Date::now();
        $closed = self::query()->whereKey($this->id)->whereNull('closed_at')->update(['closed_at' => $now, 'close_reason' => $reason->value, 'updated_at' => $now]);
        if ($closed === 1) {
            // An idle close is the system's; only an explicit one is the Agent's own act.
            AuditTrail::append(AuditEntity::AgentRuns, $this->id, AuditAction::Closed, $reason === RunClosure::Explicit ? $this->agent_id : null, ['closed_at' => null, 'close_reason' => null], ['closed_at' => $now->toJSON(), 'close_reason' => $reason->value]);
        }
        $this->refresh();
    }

    public function touchActivity(): void
    {
        self::query()->whereKey($this->id)->whereNull('closed_at')->update(['last_activity_at' => Date::now()]);
    }

    /**
     * The Runs the principal may see: an Agent's own, or all for an Administrator; 403 for anyone else.
     *
     * @return Builder<self>
     */
    public static function visibleTo(Principal $principal): Builder
    {
        return match (true) {
            $principal->isAgent() => self::query()->where('agent_id', $principal->id),
            $principal->is_admin => self::query(),
            default => throw new AccessDeniedHttpException('Only Agents and Administrators see Agent Runs'),
        };
    }

    /** @param list<string> $tools */
    public static function open(Principal $agent, ?Incident $incident, string $model, array $tools, string $purpose): self
    {
        $now = Date::now();

        return self::query()->create([
            'agent_id' => $agent->id,
            'incident_id' => $incident?->id,
            'model' => $model,
            'tools' => $tools,
            'purpose' => $purpose,
            'opened_at' => $now,
            'last_activity_at' => $now,
        ]);
    }
}
