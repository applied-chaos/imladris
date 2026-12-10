<?php

declare(strict_types=1);

namespace App\Timeline;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The parallel lanes of the master timeline. Attacker and defender activity never share one; `TrackMap` decides which an item sits on. */
#[TypeScript]
enum Track: string
{
    case Attacker = 'attacker';
    case Exfiltration = 'exfiltration';
    case Defender = 'defender';
    case Remediation = 'remediation';
    case Investigation = 'investigation';
}
