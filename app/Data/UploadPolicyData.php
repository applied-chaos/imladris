<?php

declare(strict_types=1);

namespace App\Data;

use App\Evidence\UploadPath;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class UploadPolicyData extends Data
{
    public function __construct(public UploadPath $path, public int $threshold_bytes) {}
}
