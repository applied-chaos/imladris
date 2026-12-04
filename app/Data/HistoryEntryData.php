<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class HistoryEntryData extends Data
{
    /** @param list<HistoryChangeData> $changes */
    public function __construct(
        public int $id,
        public string $occurred_at,
        public string $author,
        public string $subject,
        public string $action,
        #[DataCollectionOf(HistoryChangeData::class)]
        public array $changes,
    ) {}
}
