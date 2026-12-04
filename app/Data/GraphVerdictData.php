<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\VerdictValue;
use App\Records\Confidence;
use App\Records\ReviewState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GraphVerdictData extends Data
{
    public function __construct(
        public string $code,
        public VerdictValue $verdict,
        public ReviewState $review_state,
        public ?int $confidence,
        public ?Confidence $confidence_label,
        public string $created_by,
        public bool $created_by_agent,
    ) {}
}
