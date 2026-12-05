<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;

final readonly class ReferenceField
{
    /** @param list<Kind> $kinds */
    private function __construct(public array $kinds, public bool $list) {}

    public static function to(Kind ...$kinds): self
    {
        return new self(array_values($kinds), false);
    }

    public static function listOf(Kind ...$kinds): self
    {
        return new self(array_values($kinds), true);
    }
}
