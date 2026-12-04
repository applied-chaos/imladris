<?php

declare(strict_types=1);

namespace App\Auth;

final readonly class OidcIdentity
{
    public function __construct(public Claims $claims, public ?string $refreshToken) {}
}
