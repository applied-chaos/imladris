<?php

declare(strict_types=1);

namespace App\Data;

use App\Findings\Support\Problem;
use App\Findings\Support\SupportState;
use App\Models\PrincipalKind;
use App\OpenApi\StringList;
use App\Records\Confidence;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\Text\Markdown;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Finding with its Citations, support chain and the Findings citing it; its own fields are repeated flat so a list row and a detail read alike. */
#[TypeScript]
final class FindingDetailData extends Data
{
    /**
     * @param  list<Problem>  $problems
     * @param  list<FindingCitationData>  $citations  oldest first
     * @param  list<CitedByData>  $cited_by
     * @param  list<TagData>  $tags
     */
    public function __construct(
        public string $code,
        public string $statement,
        public ?int $confidence,
        public ?Confidence $confidence_label,
        public SupportState $state,
        public bool $supported,
        #[StringList, LiteralTypeScriptType('("no_evidence" | "cycle" | "rejected" | "proposed")[]')]
        public array $problems,
        public ?string $why,
        public string $created_by,
        public PrincipalKind $author_kind,
        public ReviewState $review_state,
        public string $updated_at,
        public int $version,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        public string $created_at,
        public string $narrative,
        public string $narrative_html,
        #[DataCollectionOf(FindingCitationData::class)]
        public array $citations,
        #[DataCollectionOf(CitedByData::class)]
        public array $cited_by,
        public SupportData $support,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
    ) {}

    /**
     * @param  list<FindingCitationData>  $citations
     * @param  list<CitedByData>  $citedBy
     */
    public static function fromSummary(FindingData $f, string $createdAt, string $narrative, array $citations, array $citedBy, SupportData $support): self
    {
        return new self(
            $f->code, $f->statement, $f->confidence, $f->confidence_label, $f->state, $f->supported, $f->problems, $f->why,
            $f->created_by, $f->author_kind, $f->review_state, $f->updated_at, $f->version, $f->tlp, $f->pap, $f->tlp_inherited, $f->pap_inherited, $createdAt,
            $narrative, Markdown::toHtml($narrative), $citations, $citedBy, $support, $f->tags,
        );
    }
}
