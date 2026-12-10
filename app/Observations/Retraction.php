<?php

declare(strict_types=1);

namespace App\Observations;

use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The withdrawal of an Observation found to be wrong (ADR 0045). The Observation stays as it was; this row says why it
 * should no longer be relied on and may name the Observation that replaces it. Immutable, like the Observation.
 *
 * @property string $id
 * @property string $incident_id
 * @property string $observation_id
 * @property string|null $replaced_by_id
 * @property string $reason
 * @property string $retracted_by
 * @property string|null $agent_run_id
 * @property CarbonImmutable $retracted_at
 * @property-read Observation $observation
 * @property-read Observation|null $replacement
 * @property-read Principal $retractor
 */
final class Retraction extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'observation_retractions';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new \LogicException('Retractions are immutable.'));
        self::deleting(static fn (): never => throw new \LogicException('Retractions are never deleted.'));
    }

    protected function casts(): array
    {
        return ['retracted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Observation, $this> */
    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class);
    }

    /** @return BelongsTo<Observation, $this> */
    public function replacement(): BelongsTo
    {
        return $this->belongsTo(Observation::class, 'replaced_by_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function retractor(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'retracted_by');
    }
}
