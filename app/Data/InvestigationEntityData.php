<?php

declare(strict_types=1);

namespace App\Data;

use App\Entities\EntityKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Entity in an Investigation's scope, as named now. After a merge it is the surviving Entity (ADR 0047). */
#[TypeScript]
final class InvestigationEntityData extends Data
{
    public function __construct(public string $id, public string $reference, public string $name, public EntityKind $kind) {}
}
