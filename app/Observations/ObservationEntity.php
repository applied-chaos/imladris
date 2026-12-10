<?php

declare(strict_types=1);

namespace App\Observations;

use App\Entities\Entity;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Entity link of an Observation, stored against the Entity the submitter's reference meant after merge redirects.
 *
 * @property string $id
 * @property string $observation_id
 * @property string $entity_id
 * @property string|null $role
 * @property-read Entity $entity
 */
final class ObservationEntity extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'observation_entities';

    protected $guarded = [];

    /** @return BelongsTo<Entity, $this> */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }
}
