<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A person offered in the Add member picker. */
#[TypeScript]
final class PrincipalChoiceData extends Data
{
    public function __construct(public string $username, public string $display_name) {}
}
