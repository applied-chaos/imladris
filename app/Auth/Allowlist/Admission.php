<?php

declare(strict_types=1);

namespace App\Auth\Allowlist;

final readonly class Admission
{
    private function __construct(public bool $allowed, public bool $admin) {}

    public static function refused(): self
    {
        return new self(false, false);
    }

    public static function allowed(bool $admin): self
    {
        return new self(true, $admin);
    }
}
