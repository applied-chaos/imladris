<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\ObservationEntity;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Entity an Observation is about, as named now (the current Revision), with its role in the event. */
#[TypeScript]
final class ObservationEntityData extends Data
{
    public function __construct(public string $id, public string $reference, public string $name, public ?string $role) {}

    /** The Entity must have its `current` Revision loaded. */
    public static function fromLink(ObservationEntity $link): self
    {
        return new self($link->entity->id, $link->entity->reference, $link->entity->current?->typed()->name ?? $link->entity->reference, $link->role);
    }
}
