<?php

declare(strict_types=1);

namespace App\Data;

use App\Imports\ImportRunStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An accept run: `done` of `total` claims accepted so far; the lists are filled when it finishes (or stops). */
#[TypeScript]
final class AcceptImportData extends Data
{
    /**
     * @param  list<string>  $accepted
     * @param  list<AcceptSkippedData>  $skipped
     * @param  list<string>  $problems
     */
    public function __construct(
        public ImportRunStatus $status,
        public int $total,
        public int $done,
        public array $accepted,
        #[DataCollectionOf(AcceptSkippedData::class)] public array $skipped,
        public array $problems,
    ) {}
}
