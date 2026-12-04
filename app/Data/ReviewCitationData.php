<?php

declare(strict_types=1);

namespace App\Data;

use App\Citations\Stance;
use App\Findings\Support\NodeKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a claim cites. Restricted Evidence the reader is not named on shows its code only. */
#[TypeScript]
final class ReviewCitationData extends Data
{
    public function __construct(
        public string $code,
        public NodeKind $kind,
        public Stance $stance,
        public string $label,
        public string $locator,
        public string $excerpt,
    ) {}
}
