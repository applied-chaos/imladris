<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ProposedMoveData extends Data
{
    public function __construct(public string $code, public string $author, public PrincipalKind $author_kind) {}
}
