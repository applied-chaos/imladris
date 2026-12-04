<?php

declare(strict_types=1);

namespace App\Data;

use App\Timeline\ExportFormat;
use App\Timeline\ExportStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Timeline export job and, once `succeeded`, the record of the file that left the system. */
#[TypeScript]
final class TimelineExportData extends Data
{
    /**
     * @param  string|null  $sha256  of the exported file; set when the job succeeds
     * @param  string  $exported_by  who asked for it
     */
    public function __construct(
        public string $id,
        public ExportFormat $format,
        public ExportStatus $status,
        public ?string $sha256,
        public ?int $size_bytes,
        public ?int $event_count,
        public ?string $error,
        public string $exported_by,
        public string $requested_at,
        public ?string $finished_at,
        public int $version,
    ) {}
}
