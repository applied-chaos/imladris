<?php

declare(strict_types=1);

namespace App\Imports;

/** A bundle that passed the published schema: header plus records, each still the raw decoded array. */
final readonly class Bundle
{
    /**
     * @param  list<BundleRecord>  $records
     * @param  list<int>  $lines  source line of each record (NDJSON), empty for JSON
     */
    public function __construct(
        public string $version,
        public string $source,
        public ?Parser $parser,
        public array $records,
        public array $lines = [],
    ) {}

    public function isV2(): bool
    {
        return BundleReader::atLeast($this->version, '2.0');
    }
}
