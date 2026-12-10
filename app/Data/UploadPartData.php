<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One part to upload: PUT exactly `size` bytes to `url` and keep the `ETag` response header. */
#[TypeScript]
final class UploadPartData extends Data
{
    public function __construct(public int $number, public int $size, public string $url) {}
}
