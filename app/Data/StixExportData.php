<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Tlp;
use App\Stix\StixExport;
use App\Stix\StixSettings;
use App\Timeline\ExportStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A STIX export job and, once `succeeded`, the record of the file that left the system. */
#[TypeScript]
final class StixExportData extends Data
{
    /**
     * @param  string|null  $sha256  of the exported file; set when the job succeeds
     * @param  string  $exported_by  who asked for it
     * @param  Tlp  $ceiling  the Export Ceiling; records marked above it, and Restricted Evidence, are left out
     * @param  bool  $name_individuals  authors are named instead of the organisation
     * @param  int|null  $omitted_above_ceiling  records left out for their marking; set when the job succeeds
     * @param  int|null  $citations_withheld  Citations left out because their Evidence is Restricted or above the ceiling
     */
    public function __construct(
        public string $id,
        public ExportStatus $status,
        public Tlp $ceiling,
        public bool $name_individuals,
        public ?string $sha256,
        public ?int $size_bytes,
        public ?int $object_count,
        public ?int $omitted_above_ceiling,
        public ?int $citations_withheld,
        public ?string $error,
        public string $exported_by,
        public string $requested_at,
        public ?string $finished_at,
        public int $version,
    ) {}

    public static function of(StixExport $e): self
    {
        $settings = StixSettings::fromArray($e->options);

        return new self(
            $e->id,
            $e->status,
            $settings->ceiling ?? Tlp::Clear,
            $settings->nameIndividuals,
            $e->sha256,
            $e->size_bytes,
            $e->object_count,
            $e->omitted_above_ceiling,
            $e->citations_withheld,
            $e->error,
            $e->author->username,
            $e->created_at?->toIso8601ZuluString() ?? '',
            $e->finished_at?->toIso8601ZuluString(),
            $e->version,
        );
    }
}
