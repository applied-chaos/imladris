<?php

declare(strict_types=1);

namespace App\Timeline;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How an Event is known (ADR 0040). */
#[TypeScript]
enum EventBasis: string
{
    case Measured = 'measured';
    case Inferred = 'inferred';
    case Assumed = 'assumed';
    case OwnerStated = 'owner-stated';
    case Unresolved = 'unresolved';

    public function label(): string
    {
        return ucfirst(str_replace('-', ' ', $this->value));
    }
}
