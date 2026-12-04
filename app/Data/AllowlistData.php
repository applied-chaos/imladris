<?php

declare(strict_types=1);

namespace App\Data;

use App\OpenApi\StringList;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The sign-in allowlist: environment entries first. `providers` are the enabled sign-in providers, primary first. */
#[TypeScript]
final class AllowlistData extends Data
{
    /**
     * @param  list<AllowlistEntryData>  $entries
     * @param  list<string>  $providers
     */
    public function __construct(
        #[DataCollectionOf(AllowlistEntryData::class)]
        public array $entries,
        public ?string $primary,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $providers,
    ) {}
}
