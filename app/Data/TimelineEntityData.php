<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Entity an item is about, as named now (after merge redirects); `role` is how an Observation or Assertion uses it. */
#[TypeScript]
final class TimelineEntityData extends Data
{
    public function __construct(public string $id, public string $reference, public string $name, public ?string $role) {}
}
