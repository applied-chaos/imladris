<?php

declare(strict_types=1);

namespace App\Agents;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * One Passport token issued to an Agent for one Incident. Usage columns are bumped with plain queries,
 * so a request never creates a version or an audit row; issuing and revoking do.
 *
 * @property string $incident_id
 * @property string $principal_id
 * @property string $issued_by
 * @property string $passport_token_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $last_used_at
 * @property int $use_count
 * @property-read Principal $agent
 * @property-read Principal $issuer
 */
final class AgentToken extends Record
{
    protected $table = 'agent_tokens';

    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'use_count' => 'integer',
        ];
    }

    public function status(): AgentTokenStatus
    {
        return match (true) {
            $this->revoked_at !== null => AgentTokenStatus::Revoked,
            $this->expires_at->isPast() => AgentTokenStatus::Expired,
            default => AgentTokenStatus::Active,
        };
    }

    public function isActive(): bool
    {
        return $this->status() === AgentTokenStatus::Active;
    }

    public function recordUse(?string $ip): void
    {
        self::query()->whereKey($this->id)->toBase()->update([
            'last_used_at' => Date::now(),
            'last_used_ip' => $ip,
            'use_count' => DB::raw('use_count + 1'),
        ]);
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'principal_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'issued_by');
    }
}
