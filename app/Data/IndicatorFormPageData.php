<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The New and Edit Indicator form. `detail` is null for a new Indicator. */
#[TypeScript]
final class IndicatorFormPageData extends Data
{
    public function __construct(public ?IndicatorDetailData $detail, public bool $agent) {}
}
