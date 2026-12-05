<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Indicator's page. `can_write` follows the closed-Incident rule. */
#[TypeScript]
final class IndicatorPageData extends Data
{
    public function __construct(public IndicatorDetailData $detail, public bool $can_write) {}
}
