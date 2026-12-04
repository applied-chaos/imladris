<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ImportRecordsData extends Data
{
    /** @param list<ImportRecordData> $items */
    public function __construct(public int $total, #[DataCollectionOf(ImportRecordData::class)] public array $items) {}
}
