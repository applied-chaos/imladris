<?php

declare(strict_types=1);

namespace App\Data;

use App\Findings\Support\SupportState;
use App\Models\PrincipalKind;
use App\Records\Confidence;
use App\Records\ReviewState;
use App\Review\ReviewKind;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A claim in the review queue. */
#[TypeScript]
final class ReviewClaimData extends Data
{
    /**
     * @param  SupportState|null  $support  null for Observations: Evidence is not needed to accept them
     * @param  int  $counted_links  supporting Citations that count toward support
     * @param  string|null  $import_code  the Import that created the claim, if any
     * @param  list<TagData>  $tags
     */
    public function __construct(
        public string $code,
        public ReviewKind $kind,
        public string $claim,
        public string $author,
        public PrincipalKind $author_kind,
        public ReviewState $review_state,
        public ?SupportState $support,
        public int $counted_links,
        public ?int $confidence,
        public ?Confidence $confidence_label,
        public string $proposed_at,
        public ?string $import_code = null,
        #[DataCollectionOf(TagData::class)]
        public array $tags = [],
    ) {}
}
