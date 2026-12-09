<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The search form as the page was asked: every value is the text typed, empty when not given. */
#[TypeScript]
final class SearchQueryData extends Data
{
    public function __construct(
        public string $q,
        public string $namespace,
        public string $identifier,
        public string $at,
        public string $incident,
        public string $entity,
        public string $kind,
        public string $type,
        public string $from,
        public string $to,
        public string $confidence,
        public string $disposition,
        public string $review_status,
    ) {}
}
