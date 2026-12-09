<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of the Role Grants in force on an Incident (its own and its ancestors'), oldest first. */
#[TypeScript]
final class RoleGrantPage extends Data
{
    /** @param list<RoleGrantData> $data */
    public function __construct(
        #[DataCollectionOf(RoleGrantData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
