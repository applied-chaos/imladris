<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;

/** A field that holds the code of another Observation (a list of codes when `list`), and the kinds it may point at. */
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
