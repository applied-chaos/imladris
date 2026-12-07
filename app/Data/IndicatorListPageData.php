<?php

declare(strict_types=1);

namespace App\Data;

use App\Indicators\PatternType;
use App\Indicators\Validity;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `filter_error` is set and the rows are empty when `filter` was refused. */
#[TypeScript]
final class IndicatorListPageData extends Data
{
    public function __construct(public IndicatorListData $list, public ?PatternType $pattern_type, public ?Validity $valid, public string $filter, public ?string $filter_error, public bool $can_write, public int $total, public int $offset, public int $limit) {}
}
