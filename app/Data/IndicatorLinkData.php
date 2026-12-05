<?php

declare(strict_types=1);

namespace App\Data;

use App\Indicators\IndicatorRelation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What an Indicator is based on or indicates: an Observation of the Incident (`reference` false) or a Reference Data item. */
#[TypeScript]
final class IndicatorLinkData extends Data
{
    /** @param string $kind  the Observation kind or Reference Data kind */
    public function __construct(
        public IndicatorRelation $relation,
        public string $code,
        public string $kind,
        public string $name,
        public bool $reference,
    ) {}
}
