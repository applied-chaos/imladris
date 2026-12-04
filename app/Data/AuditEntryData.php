<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AuditEntryData extends Data
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function __construct(
        public int $sequence,
        public string $occurred_at,
        public string $author,
        public string $entity_type,
        public string $action,
        #[LiteralTypeScriptType('Record<string, unknown> | null')]
        public ?array $before,
        #[LiteralTypeScriptType('Record<string, unknown> | null')]
        public ?array $after,
    ) {}
}
