<?php

declare(strict_types=1);

namespace App\Actions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How far a Course of Action has got; separate from its Review State (ADR 0032). */
#[TypeScript]
enum ActionStatus: string
{
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Done = 'done';
    case Abandoned = 'abandoned';
}
