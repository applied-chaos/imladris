<?php

declare(strict_types=1);

namespace App\Agents;

use Laravel\Passport\Token;

/** A token just issued: `secret` is the bearer string, shown once and not stored in plain text. */
final readonly class IssuedToken
{
    public function __construct(public string $secret, public Token $token) {}
}
