<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The body of a 409 that names records: the sentence for people, and the codes (Observation, Finding, Evidence, Import ... codes) for code. */
#[TypeScript]
final class ConflictData extends Data
{
    /** @param  list<string>  $codes */
    public function __construct(public string $message, public array $codes) {}
}
