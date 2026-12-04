<?php

declare(strict_types=1);

namespace App\ReferenceData;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The records that can link to Reference Data. Findings join when they exist. */
#[TypeScript]
enum LinkSource: string
{
    case Observation = 'observation';
    case Event = 'event';
}
