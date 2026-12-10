<?php

declare(strict_types=1);

namespace App\Actions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Why an Action was taken. It decides the Action's track on the master timeline: the track is the purpose, `other` having none of its own. */
#[TypeScript]
enum ActionPurpose: string
{
    case Containment = 'containment';
    case Remediation = 'remediation';
    case Investigation = 'investigation';
    case Other = 'other';
}
