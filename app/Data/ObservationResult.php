<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\SubmitStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What happened to item `index` of a submission: `created` and `duplicate` carry the `observation`, `error` carries `errors` as `JSON pointer => [messages]`; `warnings` advise on an accepted item. */
#[TypeScript]
final class ObservationResult extends Data
{
    /**
     * @param  list<ObservationIssueData>  $warnings
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public int $index,
        public SubmitStatus $status,
        public ?ObservationData $observation,
        #[DataCollectionOf(ObservationIssueData::class)]
        public array $warnings,
        public array $errors,
    ) {}
}
