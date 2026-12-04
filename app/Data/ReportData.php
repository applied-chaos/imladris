<?php

declare(strict_types=1);

namespace App\Data;

use App\Reports\IncidentReport;
use App\Reports\ReportStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Report with the content it was generated with. */
#[TypeScript]
final class ReportData extends Data
{
    public function __construct(
        public string $code,
        public ReportStatus $status,
        public string $generated_by,
        public string $generated_at,
        public ?string $approved_by,
        public ?string $approved_at,
        public int $version,
        public ReportContentData $content,
    ) {}

    public static function of(IncidentReport $report): self
    {
        return new self(
            $report->code,
            $report->status,
            $report->author->username,
            $report->created_at?->toIso8601ZuluString() ?? '',
            $report->approver?->username,
            $report->approved_at?->toIso8601ZuluString(),
            $report->version,
            $report->document(),
        );
    }
}
