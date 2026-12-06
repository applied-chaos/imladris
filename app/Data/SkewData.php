<?php

declare(strict_types=1);

namespace App\Data;

use App\OpenApi\StringList;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Host's Clock Skew: seconds added to the times its clock recorded, once accepted. */
#[TypeScript]
final class SkewData extends Data
{
    /**
     * @param  string  $label  for example +3m12s
     * @param  list<string>  $evidence  codes of the Evidence backing it
     * @param  list<TagData>  $tags
     */
    public function __construct(
        public string $code,
        public ReviewState $review_state,
        public ObservationRefData $host,
        public int $offset_seconds,
        public string $label,
        public string $note,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $evidence,
        public string $recorded_by,
        public string $recorded_at,
        public int $version,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
    ) {}
}
