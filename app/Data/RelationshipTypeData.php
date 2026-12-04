<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\Kind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RelationshipTypeData extends Data
{
    /** @param list<list<Kind>>|null $pairs (source, target) kinds the type may join; null means any pair */
    public function __construct(public string $name, public string $description, public ?array $pairs) {}
}
