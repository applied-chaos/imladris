<?php

declare(strict_types=1);

namespace App\Redactions;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a redaction review asks a Reviewer to look at again. */
#[TypeScript]
enum RedactionSubject: string
{
    case Assertion = 'assertion';
    case PublishedReport = 'published_report';
}
