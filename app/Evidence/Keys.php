<?php

declare(strict_types=1);

namespace App\Evidence;

/** Object store layout (ADR 0042). Nothing under `originals/` is ever overwritten. */
final class Keys
{
    public const array RESERVED_PREFIXES = ['staging/', 'originals/', 'derived/'];

    public static function staging(EvidenceItem $item): string
    {
        return "staging/{$item->id}";
    }

    public static function original(string $sha256): string
    {
        return "originals/sha256/{$sha256}";
    }

    public static function isReserved(string $key): bool
    {
        return array_any(self::RESERVED_PREFIXES, static fn (string $prefix): bool => str_starts_with($key, $prefix));
    }
}
