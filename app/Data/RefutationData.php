<?php

declare(strict_types=1);

namespace App\Data;

use App\Findings\Support\NodeKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RefutationData extends Data
{
    public function __construct(public string $code, public NodeKind $kind, public string $label) {}
}
