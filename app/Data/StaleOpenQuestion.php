<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the change was based on an older version; `current` is the Open Question as stored now. */
#[TypeScript]
final class StaleOpenQuestion extends Data
{
    public function __construct(public string $message, public OpenQuestionData $current, public string $code = 'version.stale') {}
}
