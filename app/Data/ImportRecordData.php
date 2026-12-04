<?php

declare(strict_types=1);

namespace App\Data;

use App\Imports\Outcome;
use App\Imports\RecordType;
use App\Records\ReviewState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ImportRecordData extends Data
{
    /** @param list<string> $warnings */
    public function __construct(
        public string $code,
        public RecordType $type,
        public string $record,
        public Outcome $outcome,
        public array $warnings,
        public ReviewState $review_state,
        public bool $tombstoned,
    ) {}
}
