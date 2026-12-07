<?php

declare(strict_types=1);

namespace App\Timeline;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Who acted in an Event (ADR 0040). A null Actor side reads as `unknown`. */
#[TypeScript]
enum ActorSide: string
{
    case Attacker = 'attacker';
    case Responder = 'responder';
    case Other = 'other';
    case Unknown = 'unknown';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
