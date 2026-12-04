<?php

declare(strict_types=1);

namespace App\Evidence;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A part number and the presigned URL to PUT its bytes to. */
#[TypeScript]
final class UploadPart extends Data
{
    public function __construct(public int $number, public string $url) {}
}
