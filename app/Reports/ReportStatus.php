<?php

declare(strict_types=1);

namespace App\Reports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ReportStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';
}
