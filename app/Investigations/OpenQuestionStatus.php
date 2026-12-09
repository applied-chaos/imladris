<?php

declare(strict_types=1);

namespace App\Investigations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum OpenQuestionStatus: string
{
    case Open = 'open';
    case Answered = 'answered';
    case Dropped = 'dropped';
}
