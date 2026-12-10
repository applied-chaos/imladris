<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One page of an Incident's audit history, oldest first. */
#[TypeScript]
final class AuditExportPage extends Data
{
    /** @param list<AuditEntryData> $data */
    public function __construct(
        #[DataCollectionOf(AuditEntryData::class)]
        public array $data,
        public ?string $next_cursor,
    ) {}
}
