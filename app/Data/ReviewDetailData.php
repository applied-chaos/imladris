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

/** A claim under review with its Citations, support chain, last decision and the Findings relying on it; queue fields are repeated flat. */
#[TypeScript]
final class ReviewDetailData extends Data
{
    /**
     * @param  string|null  $author_issuer  for an Agent author, who issued its latest token
     * @param  string|null  $reviewed_by  who made the latest decision
     * @param  list<ReviewCitationData>  $citations
     * @param  list<ReliantFindingData>  $relied_on_by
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
        public ?string $import_code,
        public ?string $author_issuer,
        public ?string $reviewed_by,
        public ?string $reviewed_at,
        public string $reason,
        #[DataCollectionOf(ReviewCitationData::class)]
        public array $citations,
        public ?SupportData $support_detail,
        #[DataCollectionOf(ReliantFindingData::class)]
        public array $relied_on_by,
    ) {}

    /**
     * @param  list<ReviewCitationData>  $citations
     * @param  list<ReliantFindingData>  $reliant
     */
    public static function fromSummary(ReviewClaimData $c, ?string $issuer, ?string $reviewedBy, ?string $reviewedAt, string $reason, array $citations, ?SupportData $support, array $reliant): self
    {
        return new self($c->code, $c->kind, $c->claim, $c->author, $c->author_kind, $c->review_state, $c->support, $c->counted_links, $c->confidence, $c->confidence_label, $c->proposed_at, $c->import_code, $issuer, $reviewedBy, $reviewedAt, $reason, $citations, $support, $reliant);
    }
}
