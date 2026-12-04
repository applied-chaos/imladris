<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\Records\Confidence;
use App\Records\ReviewState;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GraphEdgeData extends Data
{
    /** @param list<CitationData> $citations Restricted Evidence the viewer is not named on shows its code only */
    public function __construct(
        public string $code,
        public string $type,
        public string $source,
        public string $target,
        public ?string $start_time,
        public ?string $stop_time,
        public ?int $confidence,
        public ?Confidence $confidence_label,
        public string $description,
        public string $created_by,
        public PrincipalKind $author_kind,
        public ReviewState $review_state,
        #[DataCollectionOf(CitationData::class)]
        public array $citations,
    ) {}
}
