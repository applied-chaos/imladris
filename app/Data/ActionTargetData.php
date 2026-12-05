<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\ActionRelation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a Course of Action mitigates or remediates: an Observation of the Incident (`reference` false) or a Reference Data item. */
#[TypeScript]
final class ActionTargetData extends Data
{
    /** @param string $kind  the Observation kind or Reference Data kind */
    public function __construct(
        public ActionRelation $relation,
        public string $code,
        public string $kind,
        public string $name,
        public bool $reference,
    ) {}
}
