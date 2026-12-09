<?php

declare(strict_types=1);

namespace App\Observations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How the Observation was read out of the Evidence: by a deterministic parser, typed up by a person, or inferred by a model. */
#[TypeScript]
enum ExtractionMethod: string
{
    case Parser = 'parser';
    case Manual = 'manual';
    case Model = 'model';
}
