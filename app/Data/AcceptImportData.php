<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AcceptImportData extends Data
{
    /**
     * @param  list<string>  $accepted
     * @param  list<AcceptSkippedData>  $skipped
     */
    public function __construct(public array $accepted, #[DataCollectionOf(AcceptSkippedData::class)] public array $skipped) {}
}
