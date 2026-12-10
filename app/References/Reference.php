<?php

declare(strict_types=1);

namespace App\References;

use Stringable;

/** A parsed display reference such as `INC-1`; the prefix is case-insensitive, the number has no leading zeros. */
final readonly class Reference implements Stringable
{
    public function __construct(public ReferenceType $type, public int $number) {}

    public static function parse(string $value): ?self
    {
        if (preg_match('/^([A-Za-z]{3})-([1-9][0-9]{0,17})$/', trim($value), $m) !== 1) {
            return null;
        }
        $type = ReferenceType::tryFrom(strtoupper($m[1]));

        return $type === null ? null : new self($type, (int) $m[2]);
    }

    public function __toString(): string
    {
        return "{$this->type->value}-{$this->number}";
    }
}
