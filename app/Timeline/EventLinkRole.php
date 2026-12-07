<?php

declare(strict_types=1);

namespace App\Timeline;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a linked Observation is to its Event (ADR 0040); `involved` is every link made without a role. */
#[TypeScript]
enum EventLinkRole: string
{
    case Source = 'source';
    case Target = 'target';
    case Involved = 'involved';
}
