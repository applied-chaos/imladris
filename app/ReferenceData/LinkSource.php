<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Findings\Support\NodeKind;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The records that can link to Reference Data. */
#[TypeScript]
enum LinkSource: string
{
    case Observation = 'observation';
    case Event = 'event';
    case Finding = 'finding';

    /** The support graph node a link built on this source depends on. */
    public function nodeKind(): NodeKind
    {
        return match ($this) {
            self::Observation => NodeKind::Observation,
            self::Event => NodeKind::Event,
            self::Finding => NodeKind::Finding,
        };
    }
}
