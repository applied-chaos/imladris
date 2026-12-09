<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The parts still to upload, with presigned URLs valid until `expires_at`; ask again after that, or after an interruption. */
#[TypeScript]
final class UploadPlanData extends Data
{
    /** @param list<UploadPartData> $parts */
    public function __construct(
        public int $part_size,
        public int $part_count,
        public string $expires_at,
        public int $uploaded_count,
        #[DataCollectionOf(UploadPartData::class)]
        public array $parts,
    ) {}
}
