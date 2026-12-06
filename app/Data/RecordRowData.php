<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\Tags\Taggable;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RecordRowData extends Data
{
    /**
     * @param  string|null  $title  null for Restricted Evidence the viewer is not named on
     * @param  ReviewState|null  $review_state  null for Evidence, which is not a claim
     * @param  list<TagData>  $tags  empty for Restricted Evidence the viewer is not named on
     */
    public function __construct(
        public Taggable $type,
        public string $code,
        public ?string $title,
        public ?ReviewState $review_state,
        public Tlp $tlp,
        public Pap $pap,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
        public string $path,
    ) {}
}
