<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Registered Evidence offered in a Citation picker. */
#[TypeScript]
final class EvidenceChoiceData extends Data
{
    public function __construct(public string $code, public string $title, public string $sha256) {}
}
