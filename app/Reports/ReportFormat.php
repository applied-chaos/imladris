<?php

declare(strict_types=1);

namespace App\Reports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReportFormat: string
{
    case Markdown = 'markdown';
    case Pdf = 'pdf';

    public function mediaType(): string
    {
        return match ($this) {
            self::Markdown => 'text/markdown; charset=utf-8',
            self::Pdf => 'application/pdf',
        };
    }

    public function extension(): string
    {
        return match ($this) {
            self::Markdown => 'md',
            self::Pdf => 'pdf',
        };
    }
}
