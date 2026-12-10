<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Records behind each Incident section, counted as that section's page lists them; null where the viewer cannot open the section. */
#[TypeScript]
final class SectionCountsData extends Data
{
    public function __construct(
        public ?int $evidence,
        public ?int $assertions,
        public ?int $review,
        public ?int $investigations,
        public ?int $reports,
    ) {}
}
