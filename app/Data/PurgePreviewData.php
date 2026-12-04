<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a Purge of one closed Incident would remove and keep. */
#[TypeScript]
final class PurgePreviewData extends Data
{
    /**
     * @param  int  $evidence_items  Evidence rows whose stored objects would be deleted
     * @param  list<CountData>  $case_data  live rows by kind; the Chain of Custody and audit entries go too
     */
    public function __construct(
        public string $code,
        public string $title,
        public string $closed_at,
        public string $expires_at,
        public bool $eligible,
        public int $evidence_items,
        public int $evidence_bytes,
        #[DataCollectionOf(CountData::class)]
        public array $case_data,
        public int $manifest_hashes,
        public string $manifest_sha256,
    ) {}
}
