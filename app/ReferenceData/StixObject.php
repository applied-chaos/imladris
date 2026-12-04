<?php

declare(strict_types=1);

namespace App\ReferenceData;

/** One Reference Data object read from a STIX 2.1 bundle, with its source `stix_id`. */
final readonly class StixObject
{
    /** @param array<string, mixed> $attributes */
    public function __construct(
        public RefKind $kind,
        public string $stixId,
        public string $name,
        public string $description,
        public string $naturalKey,
        public ?string $externalId,
        public array $attributes,
    ) {}
}
