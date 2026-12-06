<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\Records\ReviewState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Event linked to an Observation, with Clock Skew applied to its time. */
#[TypeScript]
final class GraphEventData extends Data
{
    public function __construct(
        public string $code,
        public string $title,
        public string $description,
        public string $time,
        public ReviewState $review_state,
        public PrincipalKind $author_kind,
    ) {}
}
