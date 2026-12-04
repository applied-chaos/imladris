<?php

declare(strict_types=1);

namespace App\Timeline\Export;

/** One Citation as an export shows it. Locator and excerpt are empty for Restricted Evidence. */
final readonly class CitedEvidence
{
    public function __construct(
        public string $evidence,
        public string $sha256,
        public string $stance,
        public string $locator,
        public string $excerpt,
    ) {}

    /** @return array{evidence: string, sha256: string, stance: string, locator: string, excerpt: string} */
    public function toArray(): array
    {
        return ['evidence' => $this->evidence, 'sha256' => $this->sha256, 'stance' => $this->stance, 'locator' => $this->locator, 'excerpt' => $this->excerpt];
    }
}
