<?php

declare(strict_types=1);

namespace App\Data;

use App\Imports\ImportRunStatus;
use App\Records\ReviewState;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ImportData extends Data
{
    /**
     * @param  list<string>  $problems  why a failed Import was refused
     * @param  list<ImportTypeCountData>  $counts
     * @param  list<ImportWarningData>  $validation_warnings
     * @param  list<ImportDuplicateData>  $duplicates
     */
    public function __construct(
        public string $code,
        public ImportRunStatus $status,
        public ?string $source,
        public ?string $bundle_version,
        public string $sha256,
        public array $problems,
        public string $author,
        public string $author_kind,
        public ?string $author_issuer,
        public string $received_at,
        public ?string $finished_at,
        public ReviewState $review_state,
        public int $records,
        public int $created,
        public int $matched,
        public int $warnings,
        public ?string $rolled_back_at,
        public ?string $rolled_back_by,
        #[DataCollectionOf(ImportTypeCountData::class)]
        public array $counts,
        #[DataCollectionOf(ImportWarningData::class)]
        public array $validation_warnings,
        #[DataCollectionOf(ImportDuplicateData::class)]
        public array $duplicates,
        public int $version,
        public ?ImportParserData $parser,
        public ImportReviewCountsData $review,
        public int $rolled_back,
    ) {}
}
