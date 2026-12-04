<?php

declare(strict_types=1);

namespace App\Evidence;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum UploadPath: string
{
    case Inline = 'inline';
    case Multipart = 'multipart';

    public static function forSize(int $bytes): self
    {
        return $bytes <= self::threshold() ? self::Inline : self::Multipart;
    }

    public static function threshold(): int
    {
        $threshold = config('evidence.inline_threshold_bytes');
        assert(is_int($threshold));

        return $threshold;
    }
}
