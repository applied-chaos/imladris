<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Evidence item kept as a hash after a Purge. */
#[TypeScript]
final class ManifestEntryData extends Data
{
    /**
     * @param  string  $code  Evidence code in the purged Incident
     * @param  string  $status  the Evidence status when it was purged
     */
    public function __construct(public string $code, public string $sha256, public int $size_bytes, public string $status) {}
}
