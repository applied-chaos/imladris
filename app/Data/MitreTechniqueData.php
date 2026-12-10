<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An ATT&CK technique id with its name from the vendored list. */
#[TypeScript]
final class MitreTechniqueData extends Data
{
    public function __construct(public string $id, public ?string $name) {}
}
