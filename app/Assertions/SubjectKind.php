<?php

declare(strict_types=1);

namespace App\Assertions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a subject or object reference points at. Closed so a new kind (a Vulnerability Instance, #140) is a case, not a string. */
#[TypeScript]
enum SubjectKind: string
{
    case Entity = 'entity';
}
