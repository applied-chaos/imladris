<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A sign-in identity linked to the account, for context only. */
#[TypeScript]
final class AccountIdentityData extends Data
{
    public function __construct(public string $provider, public string $username) {}
}
