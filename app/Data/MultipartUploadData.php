<?php

declare(strict_types=1);

namespace App\Data;

use App\Evidence\UploadPart;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** PUT each part's bytes to its URL, then POST the part numbers and the ETag headers S3 returned to `complete`. */
#[TypeScript]
final class MultipartUploadData extends Data
{
    /** @param list<UploadPart> $parts */
    public function __construct(
        public EvidenceData $evidence,
        public string $upload_id,
        public int $part_bytes,
        #[DataCollectionOf(UploadPart::class), LiteralTypeScriptType('App.Evidence.UploadPart[]')]
        public array $parts,
    ) {}
}
