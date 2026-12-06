<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\Observations\Kind;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ObservationData extends Data
{
    /** @param  list<TagData>  $tags */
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
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
        public ?string $category,
        public bool $category_retired,
    ) {}
}
