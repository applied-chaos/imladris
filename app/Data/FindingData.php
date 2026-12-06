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
use App\Tags\TagColour;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class FindingData extends Data
{
    /**
     * @param  list<Problem>  $problems  the kinds of break in its chains
     * @param  string|null  $why  the first problem, in words
     * @param  list<TagData>  $tags
     * @param  TagColour|null  $highlight  the colour of the first coloured Tag in Tag order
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
        #[DataCollectionOf(TagData::class)]
        public array $tags,
        public ?TagColour $highlight,
    ) {}
}
