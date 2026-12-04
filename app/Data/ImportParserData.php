<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The parser an Import Bundle header named. */
#[TypeScript]
final class ImportParserData extends Data
{
    /** @param array<string, mixed>|null $options */
    public function __construct(
        public string $name,
        public string $version,
        public ?array $options,
        public ?string $mapping_sha256,
    ) {}
}
