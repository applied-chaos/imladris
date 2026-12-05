<?php

declare(strict_types=1);

namespace App\Data;

use App\Indicators\PatternType;
use App\Indicators\Validity;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Indicator list; `pattern_type` and `valid` echo the filters the list was built with. */
#[TypeScript]
final class IndicatorListPageData extends Data
{
    public function __construct(public IndicatorListData $list, public ?PatternType $pattern_type, public ?Validity $valid, public bool $can_write) {}
}
