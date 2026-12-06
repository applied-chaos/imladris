<?php

declare(strict_types=1);

namespace App\Data;

use App\Reports\Selection\QuickSelectKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A named set of eligible codes in one Report section: the items carrying a Tag, or those a saved filter matches. */
#[TypeScript]
final class ReportQuickSelectData extends Data
{
    /** @param  list<string>  $codes */
    public function __construct(public QuickSelectKind $kind, public string $name, public array $codes) {}
}
