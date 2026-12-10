<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Body of every API error: a stable machine `code` (`idempotency.conflict`), a human `message`, and field messages for a 422. */
#[TypeScript]
final class ErrorData extends Data
{
    /** @param array<string, list<string>>|null $errors */
    public function __construct(public string $message, public string $code, public ?array $errors = null) {}
}
