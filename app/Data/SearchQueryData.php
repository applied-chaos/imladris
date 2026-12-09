<?php

declare(strict_types=1);

namespace App\Data;

use App\Assertions\Confidence;
use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use App\Search\SearchKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The search form as the page was asked: the text typed (empty when not given), and null for an enum filter left unset. */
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
        public ?SearchKind $kind,
        public string $type,
        public string $from,
        public string $to,
        public ?Confidence $confidence,
        public ?Disposition $disposition,
        public ?ReviewStatus $review_status,
    ) {}
}
