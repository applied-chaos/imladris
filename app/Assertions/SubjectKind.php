<?php

declare(strict_types=1);

namespace App\Assertions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a subject or object reference points at. Closed so a new kind is a case, not a string. */
#[TypeScript]
enum SubjectKind: string
{
    case Entity = 'entity';
    case VulnerabilityInstance = 'vulnerability_instance';
}
