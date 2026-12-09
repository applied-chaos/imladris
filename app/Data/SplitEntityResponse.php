<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A split: the Entity as revised without the moved identifiers, and the new Entity that holds them. */
#[TypeScript]
final class SplitEntityResponse extends Data
{
    public function __construct(public EntityData $source, public EntityData $created) {}
}
