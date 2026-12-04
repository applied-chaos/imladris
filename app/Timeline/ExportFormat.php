<?php

declare(strict_types=1);

namespace App\Timeline;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ExportFormat: string
{
    case Csv = 'csv';
    case Json = 'json';
    case Pdf = 'pdf';
    case Stix = 'stix';

    public function mediaType(): string
    {
        return match ($this) {
            self::Csv => 'text/csv; charset=utf-8',
            self::Json => 'application/json',
            self::Pdf => 'application/pdf',
            self::Stix => 'application/stix+json;version=2.1',
        };
    }

    public function extension(): string
    {
        return $this === self::Stix ? 'json' : $this->value;
    }
}
