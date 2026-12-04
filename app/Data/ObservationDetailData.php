<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\Observations\Kind;
use App\Records\ReviewState;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Observation with the Relationships that start or end at it; its own fields are repeated flat so a list row and a detail read alike. */
#[TypeScript]
final class ObservationDetailData extends Data
{
    /**
     * @param  list<RelationshipData>  $outgoing
     * @param  list<RelationshipData>  $incoming
     * @param  list<CitationData>  $citations  Evidence cited for the Observation itself
     */
    public function __construct(
        public string $code,
        public Kind $kind,
        public string $name,
        #[LiteralTypeScriptType('Record<string, string | number | null>')]
        public object $attributes,
        public string $created_by,
        public PrincipalKind $author_kind,
        public ReviewState $review_state,
        public string $created_at,
        public string $updated_at,
        public int $relationships,
        public ?string $merged_into,
        public int $version,
        #[DataCollectionOf(RelationshipData::class)]
        public array $outgoing,
        #[DataCollectionOf(RelationshipData::class)]
        public array $incoming,
        #[DataCollectionOf(CitationData::class)]
        public array $citations,
    ) {}

    /**
     * @param  list<RelationshipData>  $outgoing
     * @param  list<RelationshipData>  $incoming
     * @param  list<CitationData>  $citations
     */
    public static function withLinks(ObservationData $o, array $outgoing, array $incoming, array $citations): self
    {
        return new self(
            $o->code, $o->kind, $o->name, $o->attributes, $o->created_by, $o->author_kind, $o->review_state,
            $o->created_at, $o->updated_at, $o->relationships, $o->merged_into, $o->version, $outgoing, $incoming, $citations,
        );
    }
}
