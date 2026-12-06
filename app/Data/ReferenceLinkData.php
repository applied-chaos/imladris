<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Confidence;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\ReferenceData\LinkSource;
use App\ReferenceData\LinkType;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReferenceLinkData extends Data
{
    /**
     * @param  list<CitationData>  $citations
     * @param  list<TagData>  $tags
     */
    public function __construct(
        public string $code,
        public LinkType $type,
        public LinkSource $source_type,
        public string $source,
        public string $source_name,
        public ReferenceRelatedData $reference,
        public ?int $confidence,
        public ?Confidence $confidence_label,
        public string $description,
        public string $description_html,
        public ReviewState $review_state,
        public string $created_by,
        public string $created_at,
        #[DataCollectionOf(CitationData::class)]
        public array $citations,
        public int $version,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
    ) {}
}
