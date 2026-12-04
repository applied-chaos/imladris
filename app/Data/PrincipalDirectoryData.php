<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** People matching a directory search, by username; never Agents. */
#[TypeScript]
final class PrincipalDirectoryData extends Data
{
    /** @param  list<PrincipalChoiceData>  $principals */
    public function __construct(
        #[DataCollectionOf(PrincipalChoiceData::class)]
        public array $principals,
    ) {}
}
