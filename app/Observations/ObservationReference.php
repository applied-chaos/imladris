<?php

declare(strict_types=1);

namespace App\Observations;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One typed reference from an Observation to another (ADR 0029). Not a Record: the owning Observation is audited, with
 * its references by code, and versioned when they change.
 *
 * @property string $observation_id
 * @property string $field
 * @property int $position
 * @property string $referenced_id
 * @property-read Observation $referenced
 */
final class ObservationReference extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<Observation, $this> */
    public function referenced(): BelongsTo
    {
        return $this->belongsTo(Observation::class, 'referenced_id');
    }
}
