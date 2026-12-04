<?php

declare(strict_types=1);

namespace App\Data;

use App\ReferenceData\ImportStatus;
use App\ReferenceData\ReferenceImport;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The job reference for a bundle upload: poll it, or follow its audit entries, until `status` is finished. */
#[TypeScript]
final class ReferenceImportData extends Data
{
    /** @param array<string, int>|null $counts */
    public function __construct(
        public string $id,
        public ImportStatus $status,
        public string $source,
        #[LiteralTypeScriptType('Record<string, number> | null')]
        public ?array $counts,
        public int $skipped,
        public ?string $error,
        public string $created_at,
        public ?string $finished_at,
    ) {}

    public static function fromImport(ReferenceImport $import): self
    {
        return new self(
            $import->id,
            $import->status,
            $import->source,
            $import->counts,
            $import->skipped,
            $import->error,
            (string) $import->created_at?->toIso8601String(),
            $import->finished_at?->toIso8601String(),
        );
    }
}
