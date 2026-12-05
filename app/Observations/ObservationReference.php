<?php

declare(strict_types=1);

namespace App\Observations;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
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
