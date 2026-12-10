<?php

declare(strict_types=1);

namespace App\Investigations;

use Carbon\CarbonImmutable;

/** The parsed body of a write: an Investigation's whole content with Entities still as the caller named them. */
final readonly class InvestigationContent
{
    /** @param list<string> $entityReferences */
    public function __construct(
        public string $question,
        public InvestigationStatus $status,
        public array $entityReferences,
        public ?CarbonImmutable $windowFrom,
        public ?CarbonImmutable $windowUntil,
        public ?string $conclusion,
    ) {}
}
