<?php

declare(strict_types=1);

namespace App\Evidence;

use Carbon\CarbonImmutable;

/** What the collector records about an item, however its bytes arrive. */
final readonly class EvidenceMeta
{
    public function __construct(
        public string $title,
        public EvidenceType $type,
        public string $description,
        public string $sourceSystem,
        public string $collectionMethod,
        public CarbonImmutable $collectedAt,
        public ?string $collectedBy,
        public ?string $supersedes,
    ) {}
}
