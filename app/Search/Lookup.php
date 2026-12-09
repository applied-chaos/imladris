<?php

declare(strict_types=1);

namespace App\Search;

use App\References\Reference;
use Illuminate\Support\Str;

/** What was typed when it is exactly one record's name: a UUID or a display reference such as `OBS-12`. */
final readonly class Lookup
{
    private function __construct(public string $value) {}

    public static function parse(?string $text): ?self
    {
        if ($text === null) {
            return null;
        }
        $text = trim($text);

        return Str::isUuid($text) || Reference::parse($text) !== null ? new self($text) : null;
    }
}
