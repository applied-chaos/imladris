<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the change was based on an older Revision; `current` is the Entity as stored now. Other Revision types get their own `Stale<Type>` like this. */
#[TypeScript]
final class StaleEntity extends Data
{
    public function __construct(public string $message, public EntityData $current, public string $code = 'version.stale') {}
}
