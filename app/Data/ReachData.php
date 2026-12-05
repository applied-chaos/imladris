<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Host an Exposure on Software reaches; derived on read, not a claim. */
#[TypeScript]
final class ReachData extends Data
{
    /**
     * @param  string  $via  the `installed-on` Relationship code, or the Service code that names the Software
     */
    public function __construct(
        public string $exposure,
        public string $exposure_name,
        public string $software,
        public string $host,
        public string $host_name,
        public string $via,
    ) {}
}
