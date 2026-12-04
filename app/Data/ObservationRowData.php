<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\VerdictValue;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Observation as a list row: the worst live Verdict, Events linked to it and whether each marking is the Incident default. */
#[TypeScript]
final class ObservationRowData extends Data
{
    public function __construct(
        public ObservationData $observation,
        public ?VerdictValue $verdict,
        public int $events,
        public bool $tlp_inherited,
        public bool $pap_inherited,
    ) {}
}
