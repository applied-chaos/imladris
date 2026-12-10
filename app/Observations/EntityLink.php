<?php

declare(strict_types=1);

namespace App\Observations;

use App\Entities\Entity;

/** An Entity an Observation is about, with the part it plays in the event (`actor`, `target`, `source`...) if the submitter says. */
final readonly class EntityLink
{
    public function __construct(public Entity $entity, public ?string $role) {}
}
