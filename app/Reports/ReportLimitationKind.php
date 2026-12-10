<?php

declare(strict_types=1);

namespace App\Reports;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why a reader should hold an Assertion loosely: no Reviewer has judged it, a Reviewer disputed it, support changed since, or high confidence rests on one source. */
#[TypeScript]
enum ReportLimitationKind: string
{
    case Unreviewed = 'unreviewed';
    case Disputed = 'disputed';
    case Stale = 'stale';
    case SingleSource = 'single_source';
}
