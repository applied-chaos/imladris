<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the change was based on an older Revision; `current` is the Action as stored now. */
#[TypeScript]
final class StaleAction extends Data
{
    public function __construct(public string $message, public ActionData $current, public string $code = 'version.stale') {}
}
