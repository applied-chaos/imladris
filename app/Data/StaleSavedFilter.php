<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the change used a stale version; `current` is the stored saved filter. */
#[TypeScript]
final class StaleSavedFilter extends Data
{
    public function __construct(public string $message, public SavedFilterData $current) {}
}
